<?php

namespace App\Services;

use App\Enums\SalaryCalculationType;
use App\Enums\SalaryItemType;
use App\Models\Allowance;
use App\Models\Employer;
use App\Models\EmployerCompensation;
use App\Models\Position;
use Illuminate\Support\Collection;

/**
 * Which allowances people get: their position's, with any differences set on the employee.
 *
 * @phpstan-type AllowanceLine array{allowance: Allowance, source: string, type: SalaryCalculationType, value: float, default: ?array{type: SalaryCalculationType, value: float}, amount: ?float}
 */
class AllowanceService
{
    /** Follows the position. */
    public const SOURCE_POSITION = 'position';

    /** From the position, with this employee's own amount. */
    public const SOURCE_CHANGED = 'changed';

    /** Only this employee's. */
    public const SOURCE_PERSONAL = 'personal';

    /** From the position, but turned off for this employee. */
    public const SOURCE_OFF = 'off';

    /**
     * Every allowance of an employee, including the ones turned off.
     *
     * @return Collection<int, AllowanceLine>
     */
    public function forEmployee(Employer $employee, ?float $basicSalary = null): Collection
    {
        $employee->loadMissing(['position.allowances.allowance', 'allowances.allowance']);
        $lines = $employee->position ? $this->forPosition($employee->position, $basicSalary)->keyBy(fn (array $line): int => $line['allowance']->id) : collect();

        foreach ($employee->allowances as $own) {
            $default = $lines->get($own->allowance_id);

            if ($own->is_excluded) {
                if ($default) {
                    $lines->put($own->allowance_id, [...$default, 'source' => self::SOURCE_OFF, 'amount' => null]);
                }

                continue;
            }

            $lines->put($own->allowance_id, [
                'allowance' => $own->allowance,
                'source' => $default ? self::SOURCE_CHANGED : self::SOURCE_PERSONAL,
                'type' => $own->calculation_type,
                'value' => $own->value,
                'default' => $default ? ['type' => $default['type'], 'value' => $default['value']] : null,
                'amount' => $this->amount($own->calculation_type, $own->value, $basicSalary),
            ]);
        }

        return $lines->values();
    }

    /** @return Collection<int, AllowanceLine> */
    public function forPosition(Position $position, ?float $basicSalary = null): Collection
    {
        $position->loadMissing('allowances.allowance');

        return $position->allowances->sortBy('id')->values()->toBase()->map(fn ($row): array => [
            'allowance' => $row->allowance,
            'source' => self::SOURCE_POSITION,
            'type' => $row->calculation_type,
            'value' => $row->value,
            'default' => ['type' => $row->calculation_type, 'value' => $row->value],
            'amount' => $this->amount($row->calculation_type, $row->value, $basicSalary),
        ]);
    }

    /** The monthly amount, or null for a percentage when there is no salary yet. */
    public function amount(SalaryCalculationType $type, float $value, ?float $basicSalary): ?float
    {
        return match (true) {
            $type === SalaryCalculationType::Fixed => round($value, 2),
            $basicSalary === null => null,
            default => round($basicSalary * $value / 100, 2),
        };
    }

    public function monthlyTotal(Employer $employee, float $basicSalary): float
    {
        return (float) $this->forEmployee($employee, $basicSalary)->sum('amount');
    }

    /** Other earnings still set on the pay template, such as a bonus. */
    public function templateEarnings(?EmployerCompensation $compensation): float
    {
        return (float) ($compensation?->salaryStructure?->items ?? collect())
            ->where('type', SalaryItemType::Earning)
            ->sum(fn ($item): float => (float) $item->calculateAmount((float) $compensation->basic_salary));
    }

    /** Give the allowance, or change its amount. An employee's setting that matches their position's is not kept, so they follow it. */
    public function set(Position|Employer $owner, Allowance $allowance, SalaryCalculationType $type, float $value): void
    {
        if ($owner instanceof Employer) {
            $default = $owner->position()->first()?->allowances()->where('allowance_id', $allowance->id)->first();

            if ($default && $default->calculation_type === $type && abs($default->value - $value) < 0.0001) {
                $this->reset($owner, $allowance);

                return;
            }
        }

        $owner->allowances()->updateOrCreate(
            ['allowance_id' => $allowance->id],
            ['calculation_type' => $type, 'value' => $value, ...($owner instanceof Employer ? ['is_excluded' => false] : [])],
        );
        $owner->unsetRelation('allowances');
    }

    /** Stop one of the position's allowances for this employee only. */
    public function turnOff(Employer $employee, Allowance $allowance): void
    {
        $employee->allowances()->updateOrCreate(
            ['allowance_id' => $allowance->id],
            ['is_excluded' => true, 'calculation_type' => null, 'value' => null],
        );
        $employee->unsetRelation('allowances');
    }

    /** Remove it from the position, or remove the employee's own setting so they follow their position again. */
    public function reset(Position|Employer $owner, Allowance $allowance): void
    {
        $owner->allowances()->where('allowance_id', $allowance->id)->get()->each->delete();
        $owner->unsetRelation('allowances');
    }
}
