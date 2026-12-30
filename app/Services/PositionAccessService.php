<?php

namespace App\Services;

use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\Position;
use App\Models\User;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Support\Facades\DB;

/**
 * Gives a login the access roles of the positions its employee holds or is acting in,
 * and takes them away again when that stops. Roles given by hand are never touched.
 */
class PositionAccessService
{
    /** Employment statuses that hold no position access. */
    public const INACTIVE_STATUS_CODES = ['terminated', 'suspended'];

    public function syncUser(User $user): void
    {
        $wanted = $this->wantedRoleIds($user);

        DB::transaction(function () use ($user, $wanted): void {
            $granted = DB::table('position_role_grants')->where('user_id', $user->id)->pluck('role_id')->all();
            $held = $user->roles()->pluck('id')->all();

            foreach (array_diff($wanted, $held) as $roleId) {
                $user->roles()->attach($roleId);
                DB::table('position_role_grants')->updateOrInsert(['user_id' => $user->id, 'role_id' => $roleId], ['created_at' => now(), 'updated_at' => now()]);
            }

            foreach (array_diff($granted, $wanted) as $roleId) {
                $user->roles()->detach($roleId);
                DB::table('position_role_grants')->where('user_id', $user->id)->where('role_id', $roleId)->delete();
            }
        });

        $user->unsetRelation('roles');
        $user->forgetCachedPermissions();
    }

    /**
     * After the user form is saved: roles chosen there on a new login count as given by hand, and any the position
     * gives are put back if the form took them away.
     *
     * @param  array<int, int|string>  $chosenRoleIds
     */
    public function syncAfterForm(User $user, array $chosenRoleIds = []): void
    {
        DB::table('position_role_grants')->where('user_id', $user->id)->whereIn('role_id', $chosenRoleIds)->delete();

        $this->syncUser($user);
    }

    public function syncEmployer(Employer $employer): void
    {
        if ($employer->user_id && $user = User::find($employer->user_id)) {
            $this->syncUser($user);
        }
    }

    /** Re-check everyone who holds or is acting in the position, e.g. after its roles change. */
    public function syncPosition(Position $position): void
    {
        $actingIds = EmploymentAction::query()
            ->where('type', EmploymentActionType::Acting)
            ->where('status', EmploymentActionStatus::InEffect)
            ->where(fn ($query) => $query->where('to_position_id', $position->id)->orWhere('from_position_id', $position->id))
            ->pluck('employer_id');

        Employer::query()
            ->whereNotNull('user_id')
            ->where(fn ($query) => $query->where('position_id', $position->id)->orWhereIn('id', $actingIds))
            ->each(fn (Employer $employer) => $this->syncEmployer($employer));
    }

    /** Re-check every linked login and every position-granted role. */
    public function syncAll(): void
    {
        User::query()
            ->whereIn('id', Employer::whereNotNull('user_id')->select('user_id'))
            ->orWhereIn('id', DB::table('position_role_grants')->select('user_id'))
            ->each(fn (User $user) => $this->syncUser($user));
    }

    /**
     * Roles from the employee's current position (the acting one while acting) and, while acting,
     * their own position too. None while suspended or after termination.
     *
     * @return array<int, int>
     */
    public function wantedRoleIds(User $user): array
    {
        $employer = Employer::with('employmentStatus')->where('user_id', $user->id)->first();

        if (! $employer || in_array($employer->employmentStatus?->code, self::INACTIVE_STATUS_CODES, true)) {
            return [];
        }

        $positionIds = EmploymentAction::query()
            ->where('employer_id', $employer->id)
            ->where('type', EmploymentActionType::Acting)
            ->where('status', EmploymentActionStatus::InEffect)
            ->pluck('from_position_id')
            ->push($employer->position_id)
            ->filter()
            ->unique();

        return DB::table('position_role')
            ->join('roles', 'roles.id', '=', 'position_role.role_id')
            ->whereIn('position_role.position_id', $positionIds)
            ->where('roles.name', '!=', Utils::getSuperAdminName())
            ->distinct()
            ->pluck('position_role.role_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
