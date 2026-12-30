<?php

namespace App\Services;

use App\Enums\RoleScope;
use App\Models\Department;
use App\Models\Employer;
use App\Models\Ministry;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who can decide an approval step given to a role: anyone with it, or only those in one ministry or department.
 *
 * A step is an array with role_id, role_scope and, once it is known who the request is for, ministry_id and
 * department_id. Someone belongs to the ministry and department of the employee their login is linked to, and to those
 * of anyone they are acting for.
 */
class RoleApprovers
{
    /**
     * Fill in the ministry or department a step's approver must be in. Without a department, their ministry counts.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    public function place(array $step, ?int $ministryId, ?int $departmentId): array
    {
        $scope = RoleScope::of($step['role_scope'] ?? null);

        if ($scope === RoleScope::Anyone) {
            return $step;
        }

        return [
            ...$step,
            'role_scope' => $scope->value,
            'ministry_id' => $ministryId,
            'department_id' => $scope === RoleScope::Department ? $departmentId : null,
        ];
    }

    /** @param  array<string, mixed>  $step */
    public function isLimited(array $step): bool
    {
        return RoleScope::of($step['role_scope'] ?? null) !== RoleScope::Anyone;
    }

    /** @param  array<string, mixed>  $step */
    public function matches(User $user, array $step): bool
    {
        if (blank($step['role_id'] ?? null) || ! $user->roles->contains('id', $step['role_id'])) {
            return false;
        }

        if (! $this->isLimited($step)) {
            return true;
        }

        $places = $this->placesOf($user);

        return filled($step['department_id'] ?? null)
            ? in_array((int) $step['department_id'], $places['departments'], true)
            : in_array((int) ($step['ministry_id'] ?? 0), $places['ministries'], true);
    }

    /**
     * Where the person works, or is acting for someone who does. Nowhere when their login is not linked to a working
     * employee.
     *
     * @return array{ministries: array<int, int>, departments: array<int, int>}
     */
    public function placesOf(User $user): array
    {
        $employee = $user->employer;

        if (! $employee || in_array($employee->employmentStatus?->code, PositionAccessService::INACTIVE_STATUS_CODES, true)) {
            return ['ministries' => [], 'departments' => []];
        }

        $people = Employer::query()->whereKey($user->managerEmployerIds())->get(['id', 'ministry_id', 'department_id']);

        return [
            'ministries' => $people->pluck('ministry_id')->filter()->unique()->values()->all(),
            'departments' => $people->pluck('department_id')->filter()->unique()->values()->all(),
        ];
    }

    /**
     * Everyone who could decide the step.
     *
     * @param  array<string, mixed>  $step
     * @return Collection<int, User>
     */
    public function usersFor(array $step): Collection
    {
        return User::query()
            ->whereHas('roles', fn ($query) => $query->whereKey($step['role_id'] ?? 0))
            ->with(['roles', 'employer.employmentStatus'])
            ->get()
            ->filter(fn (User $user): bool => $this->matches($user, $step))
            ->values();
    }

    /**
     * The ministry or department the approver must be in, in words; null when anyone with the role can approve.
     *
     * @param  array<string, mixed>  $step
     */
    public function placeName(array $step): ?string
    {
        if (! $this->isLimited($step)) {
            return null;
        }

        return (filled($step['department_id'] ?? null)
            ? Department::find($step['department_id'])?->displayName()
            : Ministry::find($step['ministry_id'] ?? 0)?->displayName()) ?? 'No ministry';
    }
}
