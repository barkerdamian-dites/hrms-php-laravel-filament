<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\ApproverType;
use App\Enums\CompensationReason;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Enums\PayBasis;
use App\Models\ApprovalWorkflow;
use App\Models\Employer;
use App\Models\EmployerCompensation;
use App\Models\EmploymentAction;
use App\Models\EmploymentActionApproval;
use App\Models\EmploymentStatus;
use App\Models\User;
use BezhanSalleh\FilamentShield\Support\Utils;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Lifecycle of employment actions: submit → approval chain → apply on the start date
 * → (for acting and suspension) revert after the end date.
 */
class EmploymentActionService
{
    public function __construct(private SalaryScaleService $salaryScale, private PositionAccessService $access, private RoleApprovers $roleApprovers) {}

    /**
     * Create the action and its approval steps from the matching workflow.
     *
     * @param  array<string, mixed>  $data  The request dialog's fields.
     *
     * @throws LogicException When no active workflow covers this action, or the employee is already terminated.
     */
    public function submit(Employer $employer, EmploymentActionType $type, array $data): EmploymentAction
    {
        if ($employer->employmentStatus?->code === 'terminated') {
            throw new LogicException('This employee has already been terminated.');
        }

        $workflow = ApprovalWorkflow::resolveFor($type, $employer->ministry_id);

        if (! $workflow || $workflow->steps()->doesntExist()) {
            throw new LogicException("No active approval workflow is set up for {$type->label()}. Add one under Settings → Approval Workflows.");
        }

        $action = DB::transaction(function () use ($employer, $type, $data, $workflow): EmploymentAction {
            $action = EmploymentAction::create([
                ...collect($data)->only([
                    'reference_no', 'effective_from', 'effective_to', 'reason',
                    'to_ministry_id', 'to_department_id', 'to_unit_id', 'to_position_id', 'acting_for_employer_id',
                    'salary_structure_id', 'currency_code', 'basic_salary', 'pay_percentage',
                    'salary_grade', 'salary_step',
                ])->all(),
                'employer_id' => $employer->id,
                'type' => $type,
                'status' => EmploymentActionStatus::Pending,
            ]);

            foreach ($workflow->steps as $step) {
                $managerId = $step->approver_type === ApproverType::DirectManager ? $employer->manager_id : null;
                $hasNoManager = $step->approver_type === ApproverType::DirectManager && $managerId === null;

                $action->approvals()->create([
                    'step' => $step->step,
                    'name' => $step->name,
                    'approver_type' => $step->approver_type,
                    ...($step->approver_type === ApproverType::Role ? $this->roleApprovers->place(
                        ['role_id' => $step->role_id, 'role_scope' => $step->role_scope],
                        $employer->ministry_id,
                        $employer->department_id,
                    ) : []),
                    'user_id' => $step->user_id,
                    'manager_employer_id' => $managerId,
                    'status' => $hasNoManager ? ApprovalStatus::Skipped : ApprovalStatus::Pending,
                    'comment' => $hasNoManager ? 'Skipped: the employee has no direct manager.' : null,
                    'action_at' => $hasNoManager ? now() : null,
                ]);
            }

            return $action;
        });

        $this->advance($action);

        return $action->refresh();
    }

    /** Whether the user or manager may decide this step now. */
    public function canDecide(EmploymentActionApproval $approval, User|Employer $actor): bool
    {
        $action = $approval->employmentAction;

        if ($action->currentApproval()?->id !== $approval->id) {
            return false;
        }

        if ($actor instanceof Employer) {
            if ($action->employer_id === $actor->id) {
                return false;
            }

            return $approval->approver_type === ApproverType::DirectManager
                && in_array($approval->manager_employer_id, [$actor->id, ...$actor->coveredEmployerIds()], true);
        }

        if ($actor->hasRole(Utils::getSuperAdminName())) {
            return true;
        }

        if ($actor->employer?->id === $action->employer_id) {
            return false;
        }

        return match ($approval->approver_type) {
            ApproverType::Role => $this->roleApprovers->matches($actor, $approval->roleStep()),
            ApproverType::User => in_array($approval->user_id, $actor->coveredUserIds(), true),
            ApproverType::DirectManager => in_array($approval->manager_employer_id, $actor->managerEmployerIds(), true),
        };
    }

    public function approve(EmploymentActionApproval $approval, User|Employer $actor, ?string $comment = null): void
    {
        $this->decide($approval, $actor, ApprovalStatus::Approved, $comment);
        $this->advance($approval->employmentAction->refresh());
    }

    public function reject(EmploymentActionApproval $approval, User|Employer $actor, string $comment): void
    {
        DB::transaction(function () use ($approval, $actor, $comment): void {
            $this->decide($approval, $actor, ApprovalStatus::Rejected, $comment);

            $action = $approval->employmentAction;
            $action->approvals()->where('status', ApprovalStatus::Pending)->update(['status' => ApprovalStatus::Skipped]);
            $action->update(['status' => EmploymentActionStatus::Rejected, 'decided_at' => now()]);
        });
    }

    public function cancel(EmploymentAction $action): void
    {
        if (! in_array($action->status, [EmploymentActionStatus::Pending, EmploymentActionStatus::Scheduled], true)) {
            throw new LogicException('Only actions that have not started yet can be cancelled.');
        }

        DB::transaction(function () use ($action): void {
            $action->approvals()->where('status', ApprovalStatus::Pending)->update(['status' => ApprovalStatus::Skipped]);
            $action->update(['status' => EmploymentActionStatus::Cancelled]);
        });
    }

    /**
     * End an acting appointment or suspension early (or an open-ended suspension).
     */
    public function endEarly(EmploymentAction $action, CarbonInterface $lastDay): void
    {
        if ($action->status !== EmploymentActionStatus::InEffect) {
            throw new LogicException('Only actions in effect can be ended.');
        }

        if ($lastDay->lt($action->effective_from)) {
            throw new LogicException('The last day cannot be before the start date.');
        }

        $action->update(['effective_to' => $lastDay->toDateString()]);

        if ($lastDay->lt(today())) {
            $this->revert($action);
        }
    }

    /**
     * Apply approved actions that have started and revert temporary ones that have ended.
     *
     * @return array{applied: int, reverted: int}
     */
    public function processDue(?CarbonInterface $today = null): array
    {
        $today = Carbon::parse($today ?? today())->startOfDay();
        $applied = 0;
        $reverted = 0;

        EmploymentAction::query()
            ->where('status', EmploymentActionStatus::Scheduled)
            ->whereDate('effective_from', '<=', $today)
            ->orderBy('effective_from')
            ->each(function (EmploymentAction $action) use (&$applied): void {
                $this->apply($action);
                $applied++;
            });

        EmploymentAction::query()
            ->where('status', EmploymentActionStatus::InEffect)
            ->whereNotNull('effective_to')
            ->whereDate('effective_to', '<', $today)
            ->each(function (EmploymentAction $action) use (&$reverted): void {
                $this->revert($action);
                $reverted++;
            });

        return ['applied' => $applied, 'reverted' => $reverted];
    }

    private function decide(EmploymentActionApproval $approval, User|Employer $actor, ApprovalStatus $status, ?string $comment): void
    {
        if (! $this->canDecide($approval, $actor)) {
            throw new AuthorizationException('You cannot decide this approval step.');
        }

        $approval->update([
            'status' => $status,
            'comment' => $comment,
            'action_at' => now(),
            'action_by_user_id' => $actor instanceof User ? $actor->id : null,
            'action_by_employer_id' => $actor instanceof Employer ? $actor->id : null,
        ]);
    }

    /** Once every step is approved or skipped, schedule the action and apply it if it has started. */
    private function advance(EmploymentAction $action): void
    {
        if ($action->status !== EmploymentActionStatus::Pending) {
            return;
        }

        if ($action->approvals()->whereIn('status', [ApprovalStatus::Pending, ApprovalStatus::Rejected])->exists()) {
            return;
        }

        $action->update(['status' => EmploymentActionStatus::Scheduled, 'decided_at' => now()]);

        if ($action->effective_from->lte(today())) {
            $this->apply($action);

            if ($action->status === EmploymentActionStatus::InEffect && $action->effective_to?->lt(today())) {
                $this->revert($action);
            }
        }
    }

    private function apply(EmploymentAction $action): void
    {
        DB::transaction(function () use ($action): void {
            $employer = $action->employer()->lockForUpdate()->firstOrFail();
            $previousCompensation = $this->compensationOn($employer, $action->effective_from);

            $action->fill([
                'from_ministry_id' => $employer->ministry_id,
                'from_department_id' => $employer->department_id,
                'from_unit_id' => $employer->unit_id,
                'from_position_id' => $employer->position_id,
                'from_employment_status_id' => $employer->employment_status_id,
                'previous_compensation_id' => $previousCompensation?->id,
            ]);

            match ($action->type) {
                EmploymentActionType::Promotion,
                EmploymentActionType::Demotion,
                EmploymentActionType::Transfer => $this->applyReassignment($action, $employer),
                EmploymentActionType::Acting => $this->applyActing($action, $employer),
                EmploymentActionType::Suspension => $this->applySuspension($action, $employer, $previousCompensation),
                EmploymentActionType::Termination => $this->applyTermination($action, $employer),
            };

            $action->status = $action->type->isTemporary() ? EmploymentActionStatus::InEffect : EmploymentActionStatus::Completed;
            $action->applied_at = now();
            $action->save();
        });

        $this->access->syncEmployer($action->employer()->firstOrFail());
    }

    private function applyReassignment(EmploymentAction $action, Employer $employer): void
    {
        $employer->update([
            ...array_filter(['ministry_id' => $action->to_ministry_id, 'position_id' => $action->to_position_id]),
            // A transfer always sets the department and unit: none means the post sits directly under the level above.
            ...($action->to_ministry_id !== null ? ['department_id' => $action->to_department_id, 'unit_id' => $action->to_unit_id] : []),
        ]);

        $template = $action->toPosition?->salary_structure_id;

        if ($action->salary_grade !== null && $action->salary_step !== null) {
            $this->salaryScale->place($employer, $action->salary_grade, $action->salary_step, $action->effective_from, CompensationReason::EmploymentAction);

            if ($template) {
                $this->compensationOn($employer->refresh(), $action->effective_from)?->update(['salary_structure_id' => $template]);
            }

            return;
        }

        if ($action->basic_salary !== null && $action->salary_structure_id) {
            $employer->update(['pay_basis' => PayBasis::Contract, 'salary_grade' => null, 'salary_step' => null]);
            $this->addCompensation($employer, $template ?? $action->salary_structure_id, $action->currency_code, (float) $action->basic_salary, $action->effective_from);

            return;
        }

        $this->switchPayTemplate($employer, $template, $action->effective_from);
    }

    /**
     * Acting pay: the acting position's grade (or the amount entered) with that position's pay template,
     * for the acting period only.
     */
    private function applyActing(EmploymentAction $action, Employer $employer): void
    {
        if ($action->to_position_id) {
            $employer->update(['position_id' => $action->to_position_id]);
        }

        $template = $action->toPosition?->salary_structure_id;

        if ($action->salary_grade !== null && $action->salary_step !== null) {
            $this->salaryScale->payScaleAmount($employer, $action->salary_grade, $action->salary_step, $action->effective_from, CompensationReason::EmploymentAction, $action->effective_to, $template);

            return;
        }

        if ($action->basic_salary !== null && ($template ?? $action->salary_structure_id)) {
            $this->addCompensation($employer, $template ?? $action->salary_structure_id, $action->currency_code, (float) $action->basic_salary, $action->effective_from, $action->effective_to);

            return;
        }

        $this->switchPayTemplate($employer, $template, $action->effective_from, $action->effective_to);
    }

    /** Keep the basic salary but use the position's pay template, when no new salary was given. */
    private function switchPayTemplate(Employer $employer, ?int $template, CarbonInterface $from, ?CarbonInterface $to = null): void
    {
        $current = $template ? $this->compensationOn($employer, $from) : null;

        if (! $current || (int) $current->salary_structure_id === $template) {
            return;
        }

        $this->addCompensation($employer, $template, $current->currency_code, (float) $current->basic_salary, $from, $to)
            ->update(array_filter([
                'salary_scale_id' => $current->salary_scale_id,
                'salary_grade' => $current->salary_grade,
                'salary_step' => $current->salary_step,
            ], fn ($value): bool => $value !== null));
    }

    private function applySuspension(EmploymentAction $action, Employer $employer, ?EmployerCompensation $previousCompensation): void
    {
        $employer->update(['employment_status_id' => $this->statusId('suspended', 'Suspended')]);

        $percentage = $action->pay_percentage ?? 100;

        if ($previousCompensation && $percentage < 100) {
            $this->addCompensation(
                $employer,
                $previousCompensation->salary_structure_id,
                $previousCompensation->currency_code,
                round((float) $previousCompensation->basic_salary * $percentage / 100, 4),
                $action->effective_from,
                $action->effective_to,
            );
        }
    }

    private function applyTermination(EmploymentAction $action, Employer $employer): void
    {
        $employer->update([
            'employment_status_id' => $this->statusId('terminated', 'Terminated'),
            'contract_expiry_date' => $action->effective_from,
        ]);

        $this->closeCompensationAfter($employer, $action->effective_from, dropLaterOnes: true);
    }

    /** Restore what a finished acting appointment or suspension changed. */
    private function revert(EmploymentAction $action): void
    {
        DB::transaction(function () use ($action): void {
            $employer = $action->employer()->lockForUpdate()->firstOrFail();
            $lastDay = $action->effective_to ?? today()->subDay();

            if ($action->type === EmploymentActionType::Acting && $action->to_position_id && $employer->position_id === $action->to_position_id) {
                $employer->update(['position_id' => $action->from_position_id]);
            }

            if ($action->type === EmploymentActionType::Suspension) {
                $employer->update(['employment_status_id' => $action->from_employment_status_id]);
            }

            $previous = $action->previous_compensation_id ? EmployerCompensation::find($action->previous_compensation_id) : null;
            $payChanged = $action->type === EmploymentActionType::Acting
                ? $action->basic_salary !== null || $action->salary_grade !== null || $this->compensationOn($employer, $action->effective_from)?->id !== $action->previous_compensation_id
                : ($action->pay_percentage ?? 100) < 100;

            if ($previous && $payChanged) {
                $this->closeCompensationAfter($employer, $lastDay);
                $this->resumeSubstantivePay($employer->refresh(), $previous, $lastDay->copy()->addDay());
            }

            $action->update([
                'status' => EmploymentActionStatus::Completed,
                'effective_to' => $lastDay,
                'reverted_at' => now(),
            ]);
        });

        $this->access->syncEmployer($action->employer()->firstOrFail());
    }

    /**
     * Pay the employee's own grade and step again (picking up increments or scale revisions made meanwhile),
     * or the salary they had before when they are not on the scale.
     */
    private function resumeSubstantivePay(Employer $employer, EmployerCompensation $previous, CarbonInterface $from): void
    {
        if ($employer->pay_basis === PayBasis::Scale && $employer->salary_grade !== null && $employer->salary_step !== null) {
            try {
                $this->salaryScale->payScaleAmount($employer, $employer->salary_grade, $employer->salary_step, $from, CompensationReason::EmploymentAction);

                return;
            } catch (LogicException) {
                // The scale has no amount for this placement; fall back to the salary paid before.
            }
        }

        $this->addCompensation($employer, $previous->salary_structure_id, $previous->currency_code, (float) $previous->basic_salary, $from);
    }

    private function compensationOn(Employer $employer, CarbonInterface $date): ?EmployerCompensation
    {
        return $employer->compensations()
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->latest('effective_from')
            ->first()
            ?? $employer->compensations()->latest('effective_from')->first();
    }

    private function addCompensation(Employer $employer, int $structureId, ?string $currency, float $salary, CarbonInterface $from, ?CarbonInterface $to = null): EmployerCompensation
    {
        return $employer->compensations()->create([
            'salary_structure_id' => $structureId,
            'currency_code' => $currency ?? 'USD',
            'basic_salary' => $salary,
            'effective_from' => $from->toDateString(),
            'effective_to' => $to?->toDateString(),
            'change_reason' => CompensationReason::EmploymentAction,
        ]);
    }

    /** End every compensation running past the given day on that day, optionally dropping ones that would start later. */
    private function closeCompensationAfter(Employer $employer, CarbonInterface $lastDay, bool $dropLaterOnes = false): void
    {
        if ($dropLaterOnes) {
            $employer->compensations()->whereDate('effective_from', '>', $lastDay)->delete();
        }

        $employer->compensations()
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>', $lastDay))
            ->update(['effective_to' => $lastDay->toDateString()]);
    }

    private function statusId(string $code, string $name): int
    {
        return EmploymentStatus::firstOrCreate(['code' => $code], ['name' => ['en' => $name]])->id;
    }
}
