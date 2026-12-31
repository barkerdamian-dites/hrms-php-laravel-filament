<?php

namespace App\Services;

use App\Enums\ApplicantStatus;
use App\Enums\ApprovalStatus;
use App\Enums\RoleScope;
use App\Models\Applicant;
use App\Models\ApplicantApproval;
use App\Models\Employer;
use App\Models\User;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Role;

/**
 * Runs an application through its job opening's hiring workflow, one stage at a time.
 * A candidate can only be accepted once every stage has approved; a rejection at any stage ends the application.
 * Unlike leave, a stage nobody can decide is never skipped: it waits until the post is filled or a super admin decides.
 */
class HiringWorkflowService
{
    public function __construct(private LeaveApprovalChain $approvers, private RoleApprovers $roleApprovers) {}

    /** Copy the opening's workflow onto the application. False when no workflow is set up yet. */
    public function start(Applicant $applicant): bool
    {
        $opening = $applicant->jobPosition;
        $workflow = $opening?->hiringWorkflow();

        if (! $workflow || $applicant->approvals()->exists() || $applicant->status->isFinal()) {
            return false;
        }

        DB::transaction(function () use ($applicant, $opening, $workflow): void {
            foreach (array_values($workflow->steps) as $index => $step) {
                $applicant->approvals()->create([
                    ...collect($this->atOpening($step, $opening->ministry_id, $opening->department_id))->only(['name', 'applicant_status', 'position_id', 'ministry_id', 'department_id', 'unit_id', 'employer_id', 'role_id', 'role_scope'])->all(),
                    'is_shortlisted' => (bool) ($step['is_shortlisted'] ?? false),
                    'approver_type' => $step['type'],
                    'step' => $index + 1,
                    'status' => ApprovalStatus::Pending,
                ]);
            }

            $applicant->unsetRelation('approvals');
            $this->advance($applicant);
        });

        return true;
    }

    /** Whether the person may decide the application's current stage. */
    public function canDecide(Applicant $applicant, User|Employer $actor): bool
    {
        $approval = $applicant->currentApproval();

        if (! $approval || $applicant->status->isFinal()) {
            return false;
        }

        $employee = $actor instanceof Employer ? $actor : $actor->employer;

        // Staff can apply for openings too, but never decide their own application.
        if (in_array(strtolower($applicant->email), array_map(strtolower(...), array_filter([$actor->email, $employee?->email])), true)) {
            return false;
        }

        if ($actor instanceof User && $actor->hasRole(Utils::getSuperAdminName())) {
            return true;
        }

        if ($approval->approver_type === LeaveApprovalChain::TYPE_ROLE) {
            return $actor instanceof User && $this->roleApprovers->matches($actor, $approval->approverStep());
        }

        return $employee !== null && $this->approvers->approversFor($approval->approverStep())->contains('id', $employee->id);
    }

    /** @return array<int, int> Applications whose current stage the person can decide now. */
    public function awaitingIdsFor(User|Employer $actor): array
    {
        return Applicant::query()
            ->whereHas('approvals', fn ($query) => $query->where('status', ApprovalStatus::Pending))
            ->with('approvals')
            ->get()
            ->filter(fn (Applicant $applicant): bool => $this->canDecide($applicant, $actor))
            ->modelKeys();
    }

    public function approve(Applicant $applicant, User|Employer $actor, ?string $comment = null): void
    {
        DB::transaction(function () use ($applicant, $actor, $comment): void {
            $this->decide($applicant, $actor, ApprovalStatus::Approved, $comment);
            $this->advance($applicant);
        });
    }

    /**
     * End the application. While a stage is waiting only its approver can do this; before the workflow starts, or
     * after it finishes, anyone who manages applicants can.
     */
    public function reject(Applicant $applicant, User|Employer $actor, string $reason): void
    {
        if (! $this->canReject($applicant, $actor)) {
            throw new AuthorizationException('You cannot reject this application.');
        }

        DB::transaction(function () use ($applicant, $actor, $reason): void {
            if ($applicant->currentApproval()) {
                $this->decide($applicant, $actor, ApprovalStatus::Rejected, $reason);
                $applicant->approvals()->where('status', ApprovalStatus::Pending)->update(['status' => ApprovalStatus::Skipped]);
                $applicant->unsetRelation('approvals');
            }

            $applicant->update(['status' => ApplicantStatus::Rejected, 'rejection_reason' => $reason]);
        });
    }

    /** Ask an applicant for their details now, without waiting for the shortlisting stage. */
    public function requestDetails(Applicant $applicant): void
    {
        if ($applicant->status->isFinal() || $applicant->details_requested_at) {
            return;
        }

        $this->openDetailsForm($applicant);
        $applicant->save();
    }

    /** Asks for the documents the workflow lists now, which may have changed since the application came in. */
    private function openDetailsForm(Applicant $applicant): void
    {
        $workflow = $applicant->jobPosition?->hiringWorkflow();

        $applicant->required_documents = $workflow ? array_values($workflow->required_documents ?? []) : ($applicant->required_documents ?? []);
        $applicant->details_requested_at = now();
    }

    public function canReject(Applicant $applicant, User|Employer $actor): bool
    {
        if ($applicant->status->isFinal()) {
            return false;
        }

        return $applicant->currentApproval()
            ? $this->canDecide($applicant, $actor)
            : $actor instanceof User && $actor->can('update', $applicant);
    }

    /** Take on a candidate who has passed every stage. */
    public function accept(Applicant $applicant): void
    {
        if ($applicant->status !== ApplicantStatus::Approved || ! $applicant->hasCompletedWorkflow()) {
            throw new LogicException('A candidate can only be accepted once every stage of the workflow has approved.');
        }

        $applicant->update(['status' => ApplicantStatus::Hired]);
    }

    /**
     * An application's stages, for the workflow diagram.
     *
     * @return array<int, array<string, mixed>>
     */
    public function progress(Applicant $applicant): array
    {
        $applicant->loadMissing(['approvals.actionByUser', 'approvals.actionByEmployer']);
        $currentId = $applicant->currentApproval()?->id;

        return $applicant->approvals->map(fn (ApplicantApproval $approval): array => [
            ...$this->describe([...$approval->approverStep(), 'name' => $approval->name, 'applicant_status' => $approval->applicant_status->value, 'is_shortlisted' => $approval->is_shortlisted]),
            'state' => $approval->id === $currentId ? 'current' : strtolower($approval->status->value),
            'decided_by' => $approval->decidedByLabel(),
            'decided_at' => $approval->action_at,
            'comment' => $approval->comment,
        ])->all();
    }

    /**
     * A workflow's stages, for the diagram. Incomplete stages (while editing) are shown as such.
     *
     * @param  array<int|string, array<string, mixed>>  $steps
     * @return array<int, array<string, mixed>>
     */
    public function diagram(array $steps, ?int $ministryId = null, ?int $departmentId = null): array
    {
        return array_map(fn (array $step): array => $this->describe($this->atOpening($step, $ministryId, $departmentId)), array_values($steps));
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private function describe(array $step): array
    {
        $type = $step['type'] ?? null;
        $chosen = match ($type) {
            LeaveApprovalChain::TYPE_POSITION => $step['position_id'] ?? null,
            LeaveApprovalChain::TYPE_EMPLOYEE => $step['employer_id'] ?? null,
            LeaveApprovalChain::TYPE_ROLE => $step['role_id'] ?? null,
            default => null,
        };

        $base = [
            'name' => ($step['name'] ?? null) ?: 'New stage',
            'type' => $type,
            'applicant_sees' => ApplicantStatus::tryFrom((string) ($step['applicant_status'] ?? ''))?->publicLabel(),
            'is_shortlisted' => (bool) ($step['is_shortlisted'] ?? false),
            'title' => 'Choose who approves',
            'unit' => null,
            'people' => [],
            'warning' => null,
            'state' => null,
        ];

        if (blank($chosen)) {
            return $base;
        }

        $description = $this->approvers->describe($step);
        $noAccess = $type === LeaveApprovalChain::TYPE_ROLE && ! $this->roleSeesApplicants((int) $chosen)
            ? 'This role has no access to Applicants, so it can\'t open applications. Give it access under Roles.'
            : null;

        if ($type === LeaveApprovalChain::TYPE_ROLE && $this->roleApprovers->isLimited($step) && blank($step['ministry_id'] ?? null)) {
            return [...$base, 'title' => $description['title'], 'unit' => 'In the job opening\'s '.RoleScope::of($step['role_scope'])->value, 'warning' => $noAccess];
        }

        // Which ministry depends on the opening, so who holds the post isn't known yet.
        if ($type === LeaveApprovalChain::TYPE_POSITION && blank($step['ministry_id'] ?? null)) {
            return [...$base, 'title' => $description['title'], 'unit' => 'In the job opening\'s ministry'];
        }

        return [
            ...$base,
            'title' => $description['title'],
            'unit' => $description['unit'],
            'people' => $description['people'],
            'warning' => match (true) {
                $description['missing'] => 'Nobody can approve this right now. Applications will wait here.',
                default => $noAccess,
            },
        ];
    }

    private function roleSeesApplicants(int $roleId): bool
    {
        $role = Role::with('permissions')->find($roleId);

        return $role !== null && ($role->name === Utils::getSuperAdminName() || $role->permissions->contains('name', 'ViewAny:Applicant'));
    }

    /**
     * Fill in the opening's own ministry or department where a stage asks for it.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private function atOpening(array $step, ?int $ministryId, ?int $departmentId): array
    {
        if (($step['type'] ?? null) === LeaveApprovalChain::TYPE_ROLE) {
            return $this->roleApprovers->place($step, $ministryId, $departmentId);
        }

        return ($step['type'] ?? null) === LeaveApprovalChain::TYPE_POSITION && blank($step['ministry_id'] ?? null)
            ? [...$step, 'ministry_id' => $ministryId, 'department_id' => null, 'unit_id' => null]
            : $step;
    }

    private function decide(Applicant $applicant, User|Employer $actor, ApprovalStatus $status, ?string $comment): void
    {
        // Two approvers may click at once; only the first decision counts.
        $applicant->load(['approvals' => fn ($query) => $query->lockForUpdate()]);

        if (! $this->canDecide($applicant, $actor)) {
            throw new AuthorizationException('You cannot decide this stage.');
        }

        $applicant->currentApproval()->update([
            'status' => $status,
            'comment' => $comment,
            'action_at' => now(),
            'action_by_user_id' => $actor instanceof User ? $actor->id : null,
            'action_by_employer_id' => $actor instanceof Employer ? $actor->id : null,
        ]);
    }

    private function advance(Applicant $applicant): void
    {
        $applicant->load('approvals');
        $current = $applicant->currentApproval();

        // Without a shortlisting stage the details are asked for at the end, since nobody can be accepted without them.
        if (! $applicant->details_requested_at && (! $current || $current->is_shortlisted)) {
            $this->openDetailsForm($applicant);
        }

        $applicant->update(['status' => $current?->applicant_status ?? ApplicantStatus::Approved]);
    }
}
