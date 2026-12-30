<?php

namespace App\Services;

use App\Enums\ApprovalRole;
use App\Enums\ApprovalStatus;
use App\Enums\LeaveRequestStatus;
use App\Enums\RoleScope;
use App\Models\Employer;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestApproval;
use App\Models\User;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Runs a submitted leave request through the employee's leave approval chain, one step at a time.
 * Position steps are decided by whoever holds (or is acting in) the position when the step is reached,
 * unit head steps by whoever heads the unit, person steps by that person or whoever is acting for them, and role steps by
 * someone with the role (anyone, or only in the employee's own ministry or department).
 */
class LeaveApprovalService
{
    public function __construct(private LeaveApprovalChain $chain, private RoleApprovers $roleApprovers) {}

    /** Create the approval steps for a submitted request, or approve it at once when it needs no approval. */
    public function start(LeaveRequest $request): void
    {
        if ($request->approvals()->exists()) {
            return;
        }

        $employee = $request->employer;
        $policy = $request->policy ?? LeavePolicy::resolveFor($employee?->ministry_id, $request->leave_type_id);
        $plan = $employee && ($policy?->requires_approval ?? true) ? $this->chain->planFor($employee, $policy) : [];

        DB::transaction(function () use ($request, $plan): void {
            foreach ($plan as $index => ['step' => $step, 'stage' => $stage, 'approvable' => $approvable]) {
                $type = $step['type'] ?? null;
                $nobody = ! $approvable;
                $description = $this->chain->describe($step);

                $request->approvals()->create([
                    'step' => $index + 1,
                    'name' => $description['title'].($description['unit'] && ($type === LeaveApprovalChain::TYPE_POSITION || ($type === LeaveApprovalChain::TYPE_ROLE && $this->roleApprovers->isLimited($step))) ? ' · '.$description['unit'] : '')
                        .($stage === LeaveApprovalChain::STAGE_FALLBACK ? ' (nobody else could approve)' : ''),
                    'role' => $stage === LeaveApprovalChain::STAGE_CHAIN ? ApprovalRole::Manager : ApprovalRole::Final,
                    'approver_type' => $type,
                    'position_id' => $step['position_id'] ?? null,
                    'unit_id' => $step['unit_id'] ?? null,
                    'department_id' => $step['department_id'] ?? null,
                    'ministry_id' => $step['ministry_id'] ?? null,
                    'manager_employer_id' => $step['employer_id'] ?? null,
                    'role_id' => $step['role_id'] ?? null,
                    'role_scope' => RoleScope::of($step['role_scope'] ?? null)->value,
                    'status' => $nobody ? ApprovalStatus::Skipped : ApprovalStatus::Pending,
                    'comment' => $nobody ? 'Skipped: nobody could approve this step when the request was submitted.' : null,
                    'action_at' => $nobody ? now() : null,
                ]);
            }
        });

        $this->advance($request->refresh());
    }

    /** Whether the person may decide this step now. */
    public function canDecide(LeaveRequestApproval $approval, User|Employer $actor): bool
    {
        $request = $approval->leaveRequest;

        if ($request->currentApproval()?->id !== $approval->id) {
            return false;
        }

        $employee = $actor instanceof Employer ? $actor : $actor->employer;

        if ($employee !== null && $employee->id === $request->employer_id) {
            return false;
        }

        if ($actor instanceof User && $actor->hasRole(Utils::getSuperAdminName())) {
            return true;
        }

        if ($approval->approver_type === null) {
            return $this->canDecideOlderStep($approval, $actor);
        }

        if ($approval->approver_type === LeaveApprovalChain::TYPE_ROLE) {
            return $actor instanceof User && $this->roleApprovers->matches($actor, $this->stepOf($approval));
        }

        return $employee !== null && $this->chain->approversFor($this->stepOf($approval))->contains('id', $employee->id);
    }

    /**
     * Requests whose current step the person can decide now.
     *
     * @return array<int, int>
     */
    public function awaitingIdsFor(User|Employer $actor): array
    {
        return LeaveRequestApproval::query()
            ->where('status', ApprovalStatus::Pending)
            ->whereRaw('step = (select min(a.step) from leave_request_approvals a where a.leave_request_id = leave_request_approvals.leave_request_id and a.status = ?)', [ApprovalStatus::Pending->value])
            ->with('leaveRequest')
            ->get()
            ->filter(fn (LeaveRequestApproval $approval): bool => $approval->leaveRequest !== null && $this->canDecide($approval, $actor))
            ->pluck('leave_request_id')
            ->all();
    }

    public function approve(LeaveRequestApproval $approval, User|Employer $actor, ?string $comment = null): void
    {
        $this->decide($approval, $actor, ApprovalStatus::Approved, $comment);
        $this->advance($approval->leaveRequest->refresh());
    }

    public function reject(LeaveRequestApproval $approval, User|Employer $actor, string $comment): void
    {
        DB::transaction(function () use ($approval, $actor, $comment): void {
            $this->decide($approval, $actor, ApprovalStatus::Rejected, $comment);

            $request = $approval->leaveRequest;
            $request->approvals()->where('status', ApprovalStatus::Pending)->update(['status' => ApprovalStatus::Skipped]);
            $request->update(['status' => LeaveRequestStatus::Rejected->value]);
        });
    }

    /** Who decides the step, in words, with who can do so right now. */
    public function approverLabel(LeaveRequestApproval $approval): string
    {
        if ($approval->approver_type === null) {
            return $this->olderStepLabel($approval);
        }

        $description = $this->chain->describe($this->stepOf($approval));
        $label = $approval->name ?: $description['title'];

        return $approval->approver_type === LeaveApprovalChain::TYPE_ROLE || $description['people'] === []
            ? $label
            : $label.' — '.implode(', ', $description['people']);
    }

    /** @return array<string, mixed> The chain step an approval was created from. */
    private function stepOf(LeaveRequestApproval $approval): array
    {
        return [
            'type' => $approval->approver_type,
            'position_id' => $approval->position_id,
            'unit_id' => $approval->unit_id,
            'department_id' => $approval->department_id,
            'ministry_id' => $approval->ministry_id,
            'employer_id' => $approval->manager_employer_id,
            'role_id' => $approval->role_id,
            'role_scope' => $approval->role_scope,
        ];
    }

    /** Steps created before approval chains existed: assigned to a login, the line manager, or HR / final roles. */
    private function canDecideOlderStep(LeaveRequestApproval $approval, User|Employer $actor): bool
    {
        if ($actor instanceof Employer) {
            return $approval->role === ApprovalRole::Manager
                && $approval->assigned_to_user_id === null
                && in_array($this->olderManagerId($approval), [$actor->id, ...$actor->coveredEmployerIds()], true);
        }

        if ($approval->assigned_to_user_id !== null) {
            return in_array($approval->assigned_to_user_id, $actor->coveredUserIds(), true);
        }

        if ($approval->role === ApprovalRole::Manager) {
            return in_array($this->olderManagerId($approval), $actor->managerEmployerIds(), true);
        }

        $roleId = $this->chain->fallbackRoleId();

        return $roleId !== null && $actor->roles->contains('id', $roleId);
    }

    private function olderStepLabel(LeaveRequestApproval $approval): string
    {
        if ($approval->assignedToUser) {
            return $approval->assignedToUser->name;
        }

        $roleId = $this->chain->fallbackRoleId();

        return match ($approval->role) {
            ApprovalRole::Manager => 'Line manager'.(($manager = Employer::find($this->olderManagerId($approval))) ? ': '.$manager->getTranslation('full_name', 'en') : ''),
            default => Str::headline(Role::find($roleId)?->name ?? $approval->role?->label() ?? 'Approver'),
        };
    }

    private function olderManagerId(LeaveRequestApproval $approval): ?int
    {
        return $approval->manager_employer_id ?? $approval->leaveRequest->employer?->manager_id;
    }

    private function decide(LeaveRequestApproval $approval, User|Employer $actor, ApprovalStatus $status, ?string $comment): void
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

    /** Move the request's status along with its steps; fully approved once none is left waiting. */
    private function advance(LeaveRequest $request): void
    {
        if (in_array($request->status, [LeaveRequestStatus::Rejected->value, LeaveRequestStatus::Cancelled->value, LeaveRequestStatus::FinalApproved->value], true)) {
            return;
        }

        if ($request->approvals()->where('status', ApprovalStatus::Pending)->doesntExist()) {
            $request->update(['status' => LeaveRequestStatus::FinalApproved->value]);

            return;
        }

        $lastApproved = $request->approvals()->where('status', ApprovalStatus::Approved)->orderByDesc('step')->first();

        $status = match ($lastApproved?->role) {
            ApprovalRole::Manager => LeaveRequestStatus::ManagerApproved,
            ApprovalRole::Hr, ApprovalRole::Final => LeaveRequestStatus::HrApproved,
            default => LeaveRequestStatus::Submitted,
        };

        if ($request->status !== $status->value) {
            $request->update(['status' => $status->value]);
        }
    }
}
