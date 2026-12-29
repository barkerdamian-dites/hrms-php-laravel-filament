<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employer;
use App\Models\Position;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;

/**
 * Default managers by position. Each position can name the position it reports to; an employee's default manager is
 * whoever holds that position in their own department, or failing that at ministry level. When that post is vacant
 * the next position up is used (e.g. Deputy Director → Director → Permanent Secretary). Defaults never cross into
 * another ministry.
 *
 * In a unit the head comes first: its staff report to whoever holds their position's "reports to" inside the unit, or
 * else to the unit's head, and the head reports to the head of the department. A unit without a head reports to the
 * department instead. Someone in a unit never manages staff outside it by default.
 *
 * Employees whose manager was chosen by hand keep it. The rest follow the default as people join, move and leave.
 * When no default can be found, the current manager is kept.
 */
class DefaultManagerService
{
    /** Statuses whose holders cannot manage anyone. */
    public const INACTIVE_STATUS_CODES = ['terminated', 'suspended', 'resigned', 'future_hired'];

    /** The employee's default manager right now, if there is one. */
    public function defaultManagerFor(Employer $employee): ?Employer
    {
        $unit = $employee->unit_id ? Unit::find($employee->unit_id) : null;

        if (! $unit) {
            return $this->climb($employee, $this->holderFor(...)) ?? $this->chosenDepartmentHead($employee);
        }

        if ($employee->id && $unit->head_employer_id === $employee->id) {
            return $this->departmentHeadFor($employee) ?? $this->climb($employee, $this->holderFor(...));
        }

        if ($head = $unit->activeHead()) {
            return $this->climb($employee, $this->holderInUnit(...)) ?? $head;
        }

        return $this->climb($employee, fn (Employer $employee, int $positionId): ?Employer => $this->holderInUnit($employee, $positionId) ?? $this->holderInDepartment($employee, $positionId))
            ?? $this->departmentHeadFor($employee)
            ?? $this->climb($employee, $this->holderFor(...));
    }

    /**
     * The head of a department: the person chosen, or else whoever in it (outside its units) reports to nobody else
     * in the department. When several do, the one with a team, and then the one who reports to someone above the
     * department; null when that is still not clear.
     */
    public function departmentHead(Department $department): ?Employer
    {
        if ($chosen = $department->head()->ableToManage()->first()) {
            return $chosen;
        }

        $staff = $department->employers()->whereNull('unit_id')->ableToManage()->get();
        $top = $staff->reject(fn (Employer $person): bool => $person->manager_id !== null && $staff->contains('id', $person->manager_id));

        if ($top->count() > 1) {
            $managerIds = $department->employers()->whereNotNull('manager_id')->pluck('manager_id');
            $top = $top->filter(fn (Employer $person): bool => $managerIds->contains($person->id));
        }

        if ($top->count() > 1) {
            $top = $top->whereNotNull('manager_id');
        }

        return $top->count() === 1 ? $top->first() : null;
    }

    /** The head of the employee's department, unless that is the employee. */
    public function departmentHeadFor(Employer $employee): ?Employer
    {
        $department = $employee->department_id ? Department::find($employee->department_id) : null;
        $head = $department ? $this->departmentHead($department) : null;

        return $head?->id === $employee->id ? null : $head;
    }

    /** The head of the employee's department when chosen by hand, unless that is the employee. */
    public function chosenDepartmentHead(Employer $employee): ?Employer
    {
        $department = $employee->department_id ? Department::find($employee->department_id) : null;

        return $department?->head()->ableToManage()->whereKeyNot($employee->id ?? 0)->first();
    }

    /**
     * Go up from the employee's position until a post is found that someone holds.
     *
     * @param  callable(Employer, int): ?Employer  $holder
     */
    private function climb(Employer $employee, callable $holder): ?Employer
    {
        $position = $employee->position_id ? Position::find($employee->position_id) : null;
        $visited = [];

        while ($position?->reports_to_position_id && ! in_array($position->reports_to_position_id, $visited, true)) {
            $visited[] = $position->reports_to_position_id;

            if ($manager = $holder($employee, $position->reports_to_position_id)) {
                return $manager;
            }

            $position = Position::find($position->reports_to_position_id);
        }

        return null;
    }

    /** Point the employee at their default manager, unless their manager was chosen by hand. */
    public function sync(Employer $employee): void
    {
        if ($employee->manager_set_manually) {
            return;
        }

        $manager = $this->defaultManagerFor($employee);

        if ($manager && $manager->id !== $employee->manager_id && ! $this->reportsTo($manager, $employee)) {
            // A plain update: this is bookkeeping, and must not start another round of syncing.
            Employer::whereKey($employee->id)->update(['manager_id' => $manager->id]);
            $employee->setRawAttributes([...$employee->getAttributes(), 'manager_id' => $manager->id], true);
        }
    }

    /**
     * Re-check everyone following a default in the given ministries, e.g. after someone joins, moves or leaves a post.
     *
     * @param  array<int, int|null>  $ministryIds
     */
    public function syncMinistries(array $ministryIds): void
    {
        $this->following()
            ->whereIn('ministry_id', array_values(array_filter(array_unique($ministryIds))))
            ->each(fn (Employer $employee) => $this->sync($employee));
    }

    /** Re-check everyone following a default, e.g. after a position's "reports to" changes. */
    public function syncAll(): void
    {
        $this->following()->each(fn (Employer $employee) => $this->sync($employee));
    }

    /**
     * Department staff first, then unit heads, then their staff, so each is placed under someone already settled.
     *
     * @return Builder<Employer>
     */
    private function following(): Builder
    {
        return Employer::query()
            ->where('manager_set_manually', false)
            ->where(fn (Builder $query) => $query
                ->whereNotNull('unit_id')
                ->orWhereHas('position', fn (Builder $query) => $query->whereNotNull('reports_to_position_id'))
                ->orWhereHas('department', fn (Builder $query) => $query->whereNotNull('head_employer_id')))
            ->orderByRaw('case when unit_id is null then 0 when exists (select 1 from units where units.head_employer_id = employers.id) then 1 else 2 end')
            ->orderBy('id');
    }

    /** @return Builder<Employer> */
    private function holders(Employer $employee, int $positionId): Builder
    {
        return Employer::query()
            ->ableToManage()
            ->where('position_id', $positionId)
            ->whereKeyNot($employee->id ?? 0)
            ->where('ministry_id', $employee->ministry_id)
            ->orderBy('id');
    }

    private function holderInUnit(Employer $employee, int $positionId): ?Employer
    {
        return $this->holders($employee, $positionId)->where('unit_id', $employee->unit_id)->first();
    }

    private function holderInDepartment(Employer $employee, int $positionId): ?Employer
    {
        return $this->holders($employee, $positionId)->where('department_id', $employee->department_id)->whereNull('unit_id')->first();
    }

    /** Who holds the position for this employee: in their department, then at ministry level. */
    private function holderFor(Employer $employee, int $positionId): ?Employer
    {
        if ($employee->department_id && $holder = $this->holderInDepartment($employee, $positionId)) {
            return $holder;
        }

        if ($holder = $this->holders($employee, $positionId)->whereNull('department_id')->first()) {
            return $holder;
        }

        // Anywhere else in the ministry only when there is no doubt who is meant.
        $elsewhere = $this->holders($employee, $positionId)->whereNull('unit_id')->limit(2)->get();

        return $elsewhere->count() === 1 ? $elsewhere->first() : null;
    }

    /** True when the would-be manager already reports (directly or not) to the employee. */
    private function reportsTo(Employer $manager, Employer $employee): bool
    {
        $seen = [];
        $current = $manager->manager_id;

        while ($current && ! in_array($current, $seen, true)) {
            if ($current === $employee->id) {
                return true;
            }

            $seen[] = $current;
            $current = Employer::whereKey($current)->value('manager_id');
        }

        return false;
    }
}
