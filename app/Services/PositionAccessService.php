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
    public function __construct(private EmployeeLoginService $logins) {}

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

    /** Creates their login if their position gives access and they have none yet. */
    public function syncEmployer(Employer $employer): void
    {
        if ($employer->user_id) {
            if ($user = User::find($employer->user_id)) {
                $this->syncUser($user);
            }

            return;
        }

        if ($this->roleIdsFor($employer) !== []) {
            $this->logins->createFor($employer);
        }
    }

    /** Create logins for everyone whose position gives access but who has none yet. */
    public function createMissingLogins(): void
    {
        Employer::query()
            ->whereNull('user_id')
            ->where('login_removed', false)
            ->get()
            ->each(fn (Employer $employer) => $this->syncEmployer($employer));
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
            ->where(fn ($query) => $query->where('position_id', $position->id)->orWhereIn('id', $actingIds))
            ->get()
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

    /** @return array<int, int> */
    public function wantedRoleIds(User $user): array
    {
        $employer = Employer::query()->where('user_id', $user->id)->first();

        return $employer ? $this->roleIdsFor($employer) : [];
    }

    /**
     * Roles from the employee's current position (the acting one while acting) and, while acting,
     * their own position too. None while suspended or after termination.
     *
     * @return array<int, int>
     */
    private function roleIdsFor(Employer $employer): array
    {
        if (in_array($employer->employmentStatus()->value('code'), self::INACTIVE_STATUS_CODES, true)) {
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
