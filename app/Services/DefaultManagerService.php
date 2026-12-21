<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\Position;
use Illuminate\Database\Eloquent\Builder;

/**
 * Default managers by position. Each position can name the position it reports to; an employee's default manager is
 * whoever holds that position in their own department, or failing that at ministry level. When that post is vacant
 * the next position up is used (e.g. Deputy Director → Director → Permanent Secretary). Defaults never cross into
 * another ministry.
 *
 * Employees whose manager was chosen by hand keep it. The rest follow the default as people join, move and leave.
 * When no default can be found, the current manager is kept.
 */
class DefaultManagerService
{
    /** Statuses whose holders cannot manage anyone. */
    private const INACTIVE_STATUS_CODES = ['terminated', 'suspended', 'resigned', 'future_hired'];

    /** The employee's default manager right now, if their position reports to one and someone holds it. */
    public function defaultManagerFor(Employer $employee): ?Employer
    {
        $position = $employee->position_id ? Position::find($employee->position_id) : null;
        $visited = [];

        while ($position?->reports_to_position_id && ! in_array($position->reports_to_position_id, $visited, true)) {
            $visited[] = $position->reports_to_position_id;

            if ($manager = $this->holderFor($employee, $position->reports_to_position_id)) {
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

    /** @return Builder<Employer> */
    private function following(): Builder
    {
        return Employer::query()
            ->where('manager_set_manually', false)
            ->whereHas('position', fn (Builder $query) => $query->whereNotNull('reports_to_position_id'))
            ->orderBy('id');
    }

    /** Who holds the position for this employee: in their department, then at ministry level. */
    private function holderFor(Employer $employee, int $positionId): ?Employer
    {
        $holders = fn (): Builder => Employer::query()
            ->where('position_id', $positionId)
            ->whereKeyNot($employee->id ?? 0)
            ->where('ministry_id', $employee->ministry_id)
            ->whereDoesntHave('employmentStatus', fn (Builder $query) => $query->whereIn('code', self::INACTIVE_STATUS_CODES))
            ->orderBy('id');

        if ($employee->department_id && $holder = $holders()->where('department_id', $employee->department_id)->first()) {
            return $holder;
        }

        if ($holder = $holders()->whereNull('department_id')->first()) {
            return $holder;
        }

        // Anywhere else in the ministry only when there is no doubt who is meant.
        $elsewhere = $holders()->limit(2)->get();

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
