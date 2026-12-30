<?php

namespace App\Services;

use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\LeavePolicy;
use App\Models\Ministry;
use App\Models\Position;
use App\Models\Unit;
use App\Models\User;
use App\Settings\LeaveApprovalSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Who approves an employee's leave, in order.
 *
 * A step is an array: ['type' => 'position', 'position_id', 'unit_id', 'department_id', 'ministry_id'] (whoever holds
 * that position there, or is acting in it), ['type' => 'unit_head', 'unit_id'] (whoever heads that unit, or is acting
 * for them), ['type' => 'employee', 'employer_id'] (that person, or whoever is acting for them) or
 * ['type' => 'role', 'role_id', 'role_scope'] (a login with that role, e.g. HR: any, or only in the employee's own
 * ministry or department).
 *
 * By default the chain follows the chain of command: the direct manager, then each manager above them who is still
 * in the employee's department (or ministry when they have no department), ending with its head. Staff in a unit always
 * go through the head of their unit and then the head of their department, even when their manager is someone else.
 * An employee's chain can be replaced with their own list of steps. The leave policy then adds its final approver
 * (or none), and when nobody can give the top approval the request goes to the fallback approver from settings.
 */
class LeaveApprovalChain
{
    public const TYPE_POSITION = 'position';

    public const TYPE_UNIT_HEAD = 'unit_head';

    public const TYPE_EMPLOYEE = 'employee';

    public const TYPE_ROLE = 'role';

    /** Stages of a request's steps: the employee's chain, the leave policy's final approver, and the fallback. */
    public const STAGE_CHAIN = 'chain';

    public const STAGE_FINAL = 'final';

    public const STAGE_FALLBACK = 'fallback';

    /** Statuses whose holders cannot approve anything. */
    private const INACTIVE_STATUS_CODES = ['terminated', 'suspended'];

    public function __construct(private LeaveApprovalSettings $settings, private DefaultManagerService $managers, private RoleApprovers $roleApprovers) {}

    /**
     * The chain used for the employee: their own one when it has been changed, otherwise the default.
     *
     * @return array<int, array<string, mixed>>
     */
    public function for(Employer $employee): array
    {
        if (! $this->isCustom($employee)) {
            return $this->defaultFor($employee);
        }

        return array_map(fn (array $step): array => ($step['type'] ?? null) === self::TYPE_ROLE
            ? $this->roleApprovers->place($step, $employee->ministry_id, $employee->department_id)
            : $step, array_values($employee->leave_approval_chain));
    }

    public function isCustom(Employer $employee): bool
    {
        return is_array($employee->leave_approval_chain);
    }

    /**
     * Managers up to the head of the employee's department (or ministry when they have no department).
     *
     * @return array<int, array<string, mixed>>
     */
    public function defaultFor(Employer $employee): array
    {
        $people = collect();
        $manager = $employee->manager;

        while ($manager && $manager->id !== $employee->id && ! $people->contains('id', $manager->id) && $people->count() < 10) {
            if ($people->isNotEmpty() && ! $this->inSameOffice($employee, $manager)) {
                break;
            }

            $people->push($manager);
            $manager = $manager->manager;
        }

        // The heads always take part, even when a manager chosen by hand would bypass them.
        $departmentHead = $employee->unit_id ? $this->managers->departmentHeadFor($employee) : $this->managers->chosenDepartmentHead($employee);
        $heads = collect([$employee->unit?->activeHead(), $departmentHead])
            ->filter(fn (?Employer $head): bool => $head !== null && $head->id !== $employee->id && ! $people->contains('id', $head->id));

        if ($heads->isNotEmpty()) {
            $people = $people->concat($heads)->sortBy(fn (Employer $person): int => match (true) {
                $employee->unit_id && $person->unit_id === $employee->unit_id => 0,
                $person->department_id === $employee->department_id => 1,
                default => 2,
            });
        }

        return $people->map(fn (Employer $person): array => $this->stepForPerson($person))->values()->all();
    }

    /**
     * Every step a request of this policy goes through: the employee's chain, the policy's final approver, and the
     * fallback approver when nobody could give the top approval (a vacant head, nobody with the role, no manager).
     * A step nobody can approve is marked so it is skipped; the fallback makes sure leave is never approved
     * just because nobody was there to decide it.
     *
     * @return array<int, array{step: array<string, mixed>, stage: string, approvable: bool}>
     */
    public function planFor(Employer $employee, ?LeavePolicy $policy): array
    {
        $plan = array_map(fn (array $step): array => ['step' => $step, 'stage' => self::STAGE_CHAIN], $this->for($employee));

        $final = $policy?->finalStepFor($employee);

        if ($final && ! $this->sameApprover($final, end($plan)['step'] ?? null)) {
            $plan[] = ['step' => $final, 'stage' => self::STAGE_FINAL];
        }

        $plan = array_map(fn (array $entry): array => [...$entry, 'approvable' => $this->canBeApproved($entry['step'], $employee)], $plan);

        $last = end($plan);

        if ($last === false || ! $last['approvable']) {
            $fallback = ($roleId = $this->fallbackRoleId()) ? ['type' => self::TYPE_ROLE, 'role_id' => $roleId] : null;

            if ($fallback && ! $this->sameApprover($fallback, $last['step'] ?? null)) {
                $plan[] = ['step' => $fallback, 'stage' => self::STAGE_FALLBACK, 'approvable' => true];
            } elseif ($last !== false) {
                // No fallback to hand it to: keep the top step open for a super admin rather than approve unseen.
                $plan[array_key_last($plan)]['approvable'] = true;
            }
        }

        return $plan;
    }

    /**
     * Whether anyone other than the employee can decide the step right now.
     *
     * @param  array<string, mixed>  $step
     */
    public function canBeApproved(array $step, ?Employer $employee = null): bool
    {
        if (($step['type'] ?? null) === self::TYPE_ROLE) {
            if ($this->roleApprovers->isLimited($step)) {
                return $this->roleApprovers->usersFor($step)->contains(fn (User $user): bool => $user->id !== $employee?->user_id);
            }

            $role = Role::find($step['role_id'] ?? 0);

            return $role !== null && $role->users()->when($employee?->user_id, fn ($query, $userId) => $query->whereKeyNot($userId))->exists();
        }

        return $this->approversFor($step)->reject(fn (Employer $person): bool => $person->id === $employee?->id)->isNotEmpty();
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>|null  $other
     */
    private function sameApprover(array $step, ?array $other): bool
    {
        if ($other === null || ($step['type'] ?? null) !== ($other['type'] ?? null)) {
            return false;
        }

        return match ($step['type']) {
            self::TYPE_ROLE => (int) $step['role_id'] === (int) ($other['role_id'] ?? 0)
                && $this->roleApprovers->isLimited($step) === $this->roleApprovers->isLimited($other)
                && (int) ($step['department_id'] ?? 0) === (int) ($other['department_id'] ?? 0)
                && (int) ($step['ministry_id'] ?? 0) === (int) ($other['ministry_id'] ?? 0),
            self::TYPE_EMPLOYEE => (int) $step['employer_id'] === (int) ($other['employer_id'] ?? 0),
            self::TYPE_UNIT_HEAD => (int) $step['unit_id'] === (int) ($other['unit_id'] ?? 0),
            default => (int) $step['position_id'] === (int) ($other['position_id'] ?? 0)
                && (int) ($step['unit_id'] ?? 0) === (int) ($other['unit_id'] ?? 0)
                && (int) ($step['department_id'] ?? 0) === (int) ($other['department_id'] ?? 0)
                && (int) ($step['ministry_id'] ?? 0) === (int) ($other['ministry_id'] ?? 0),
        };
    }

    /**
     * A step for this person's post: head of their unit, or their position in their unit or department when they are
     * its only holder there, otherwise the person themselves.
     *
     * @return array<string, mixed>
     */
    public function stepForPerson(Employer $person): array
    {
        if ($person->unit_id && $person->unit?->activeHead()?->id === $person->id) {
            return ['type' => self::TYPE_UNIT_HEAD, 'unit_id' => $person->unit_id];
        }

        $positionId = $person->activeActing?->from_position_id ?? $person->position_id;

        if ($positionId) {
            $step = [
                'type' => self::TYPE_POSITION,
                'position_id' => $positionId,
                'unit_id' => $person->unit_id,
                'department_id' => $person->department_id,
                'ministry_id' => $person->ministry_id,
            ];

            if ($this->holdersOf($step)->count() <= 1) {
                return $step;
            }
        }

        return ['type' => self::TYPE_EMPLOYEE, 'employer_id' => $person->id];
    }

    /**
     * The employees who can decide a position, unit head or employee step right now: the holders, plus anyone acting for them
     * or acting in the position.
     *
     * @param  array<string, mixed>  $step
     * @return Collection<int, Employer>
     */
    public function approversFor(array $step): Collection
    {
        $type = $step['type'] ?? null;

        if ($type === self::TYPE_ROLE) {
            return collect();
        }

        $holders = $type === self::TYPE_POSITION
            ? $this->holdersOf($step)
            : Employer::query()->whereKey($this->personIdOf($step))->whereDoesntHave('employmentStatus', fn ($query) => $query->whereIn('code', self::INACTIVE_STATUS_CODES))->get();

        $acting = EmploymentAction::query()
            ->where('type', EmploymentActionType::Acting)
            ->where('status', EmploymentActionStatus::InEffect)
            ->where(function ($query) use ($holders, $step, $type): void {
                $query->whereIn('acting_for_employer_id', $holders->modelKeys());

                if ($type === self::TYPE_POSITION) {
                    $query->orWhere(fn ($query) => $query
                        ->where('to_position_id', $step['position_id'])
                        ->whereNull('acting_for_employer_id')
                        ->whereHas('employer', fn ($employers) => $employers->where('ministry_id', $this->ministryIdOf($step))));
                }
            })
            ->with('employer')
            ->get()
            ->pluck('employer')
            ->filter();

        return $holders->concat($acting)->unique('id')->values();
    }

    /**
     * Holders of a position step's position in its unit, department or ministry (including anyone acting in it from
     * within that office).
     *
     * @param  array<string, mixed>  $step
     * @return Collection<int, Employer>
     */
    public function holdersOf(array $step): Collection
    {
        return Employer::query()
            ->where('position_id', $step['position_id'] ?? 0)
            ->where(match (true) {
                filled($step['unit_id'] ?? null) => ['unit_id' => $step['unit_id']],
                filled($step['department_id'] ?? null) => ['department_id' => $step['department_id']],
                default => ['ministry_id' => $step['ministry_id'] ?? 0],
            })
            ->whereDoesntHave('employmentStatus', fn ($query) => $query->whereIn('code', self::INACTIVE_STATUS_CODES))
            ->get();
    }

    /**
     * A step in words, for the chain diagram and the approval trail.
     *
     * @param  array<string, mixed>  $step
     * @return array{title: string, unit: ?string, people: array<int, string>, missing: bool}
     */
    public function describe(array $step): array
    {
        $type = $step['type'] ?? null;

        if ($type === self::TYPE_ROLE) {
            $role = Role::find($step['role_id'] ?? 0);

            if ($role && $place = $this->roleApprovers->placeName($step)) {
                $people = $this->roleApprovers->usersFor($step)->pluck('name')->all();

                return [
                    'title' => Str::headline($role->name),
                    'unit' => $place,
                    'people' => $people,
                    'missing' => $people === [],
                ];
            }

            $hasMembers = $role?->users()->exists() ?? false;

            return [
                'title' => $role ? Str::headline($role->name) : 'Role no longer exists',
                'unit' => $hasMembers ? 'Anyone with this role' : 'Nobody has this role',
                'people' => [],
                'missing' => ! $hasMembers,
            ];
        }

        $people = $this->approversFor($step)->map(fn (Employer $person): string => $person->getTranslation('full_name', 'en')
            .($this->isActingFor($person, $step) ? ' (acting)' : ''))->all();

        if ($type === self::TYPE_POSITION) {
            return [
                'title' => Position::find($step['position_id'] ?? 0)?->getTranslation('name', 'en') ?? 'Position no longer exists',
                'unit' => $this->unitName($step),
                'people' => $people,
                'missing' => $people === [],
            ];
        }

        if ($type === self::TYPE_UNIT_HEAD) {
            $unit = Unit::with('department')->find($step['unit_id'] ?? 0);

            return [
                'title' => $unit ? 'Head of '.$unit->displayName() : 'Unit no longer exists',
                'unit' => $unit?->department?->displayName(),
                'people' => $people,
                'missing' => $people === [],
            ];
        }

        $person = Employer::with(['position', 'unit', 'department', 'ministry'])->find($step['employer_id'] ?? 0);

        return [
            'title' => $person?->getTranslation('full_name', 'en') ?? 'Employee no longer exists',
            'unit' => collect([$person?->position?->getTranslation('name', 'en'), $person?->workplace()])->filter()->implode(' · ') ?: null,
            'people' => array_values(array_filter($people, fn (string $name): bool => str_ends_with($name, '(acting)'))),
            'missing' => $people === [],
        ];
    }

    public function fallbackRoleId(): ?int
    {
        return $this->settings->fallback_role_id;
    }

    /** @param  array<string, mixed>  $step */
    private function unitName(array $step): ?string
    {
        if ($step['unit_id'] ?? null) {
            $unit = Unit::with('department')->find($step['unit_id']);

            return $unit ? $unit->displayName().' · '.$unit->department->displayName() : null;
        }

        if ($step['department_id'] ?? null) {
            return Department::find($step['department_id'])?->displayName();
        }

        return Ministry::find($step['ministry_id'] ?? 0)?->displayName();
    }

    /** @param  array<string, mixed>  $step */
    private function ministryIdOf(array $step): ?int
    {
        return $step['ministry_id'] ?? Department::find($step['department_id'] ?? 0)?->ministry_id;
    }

    /**
     * The one person a unit head or employee step names.
     *
     * @param  array<string, mixed>  $step
     */
    private function personIdOf(array $step): int
    {
        return (int) (($step['type'] ?? null) === self::TYPE_UNIT_HEAD
            ? Unit::whereKey($step['unit_id'] ?? 0)->value('head_employer_id')
            : $step['employer_id'] ?? 0);
    }

    /** @param  array<string, mixed>  $step */
    private function isActingFor(Employer $person, array $step): bool
    {
        $acting = $person->activeActing;

        if (! $acting) {
            return false;
        }

        return in_array($step['type'] ?? null, [self::TYPE_EMPLOYEE, self::TYPE_UNIT_HEAD], true)
            ? $acting->acting_for_employer_id === $this->personIdOf($step)
            : $acting->to_position_id === ($step['position_id'] ?? null);
    }

    /** The manager is in the employee's department, or their ministry when the employee has no department. */
    private function inSameOffice(Employer $employee, Employer $manager): bool
    {
        return $employee->department_id
            ? $manager->department_id === $employee->department_id
            : $manager->ministry_id === $employee->ministry_id;
    }
}
