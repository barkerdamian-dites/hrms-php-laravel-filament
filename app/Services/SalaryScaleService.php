<?php

namespace App\Services;

use App\Enums\CompensationReason;
use App\Enums\EmploymentActionStatus;
use App\Enums\PayBasis;
use App\Models\Employer;
use App\Models\EmployerCompensation;
use App\Models\SalaryScale;
use App\Models\SalaryStructure;
use App\Settings\SalaryProgressionSettings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Grade/step salary scale: placing employees on it, yearly step increments
 * and moving everyone onto a revised scale.
 */
class SalaryScaleService
{
    /** Status codes that are never on the payroll, whatever the settings say. */
    public const array LEFT_STATUS_CODES = ['terminated', 'resigned'];

    public function __construct(private SalaryProgressionSettings $settings) {}

    public function amount(?string $grade, ?int $step, CarbonInterface $date): ?float
    {
        return SalaryScale::inForceOn($date)?->monthlyAmountFor($grade, $step);
    }

    /**
     * @param  array<string, mixed>  $attributes  Scale details (name, effective_from, currency_code …).
     * @param  array<int, array{grade: string, step: int, amount: float}>  $points
     */
    public function createScale(array $attributes, array $points): SalaryScale
    {
        return DB::transaction(function () use ($attributes, $points): SalaryScale {
            $scale = SalaryScale::create([
                ...$attributes,
                'max_step' => $attributes['max_step'] ?? max(array_column($points, 'step')),
            ]);

            $scale->points()->createMany($points);

            return $scale;
        });
    }

    /**
     * Replace every amount on a scale with the given points.
     *
     * @param  array<int, array{grade: string, step: int, amount: float}>  $points
     */
    public function replacePoints(SalaryScale $scale, array $points, ?int $maxStep = null): void
    {
        DB::transaction(function () use ($scale, $points, $maxStep): void {
            $scale->points()->delete();
            $scale->points()->createMany($points);
            $scale->update(['max_step' => $maxStep ?? max(array_column($points, 'step'))]);
        });
    }

    /**
     * Start a new version of a scale with every amount raised (or lowered) by a percentage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function copyWithChange(SalaryScale $source, array $attributes, float $percentage): SalaryScale
    {
        $points = $source->points()->orderBy('id')->get()->map(fn ($point): array => [
            'grade' => $point->grade,
            'step' => $point->step,
            'amount' => round((float) $point->amount * (1 + $percentage / 100), 2),
        ])->all();

        return $this->createScale([
            'currency_code' => $source->currency_code,
            'amount_period' => $source->amount_period,
            'salary_structure_id' => $source->salary_structure_id,
            'max_step' => $source->max_step,
            ...$attributes,
        ], $points);
    }

    public function incrementMonthFor(Employer $employer): int
    {
        return $employer->increment_month ?? $this->settings->default_increment_month;
    }

    /**
     * Put the employee on a grade and step and start paying the scale amount from the given day.
     *
     * @throws LogicException When no scale is in force or it has no amount for that grade and step.
     */
    public function place(Employer $employer, string $grade, int $step, CarbonInterface $from, CompensationReason $reason = CompensationReason::Placement): EmployerCompensation
    {
        return DB::transaction(function () use ($employer, $grade, $step, $from, $reason): EmployerCompensation {
            $employer->update([
                'pay_basis' => PayBasis::Scale,
                'salary_grade' => $grade,
                'salary_step' => $step,
            ]);

            return $this->payScaleAmount($employer, $grade, $step, $from, $reason);
        });
    }

    /**
     * Add a compensation record paying the scale amount for a grade and step, without changing
     * the employee's substantive placement (used for acting pay and to resume substantive pay).
     *
     * @throws LogicException When no scale is in force or it has no amount for that grade and step.
     */
    public function payScaleAmount(Employer $employer, string $grade, int $step, CarbonInterface $from, CompensationReason $reason, ?CarbonInterface $to = null, ?int $structureId = null): EmployerCompensation
    {
        $scale = SalaryScale::inForceOn($from) ?? throw new LogicException('No salary scale is in force on '.$from->toFormattedDateString().'. Upload one under Payroll & Compensation → Salary Scales.');
        $amount = $scale->monthlyAmountFor($grade, $step) ?? throw new LogicException("The salary scale \"{$scale->name}\" has no amount for grade {$grade}, step {$step}.");

        $attributes = [
            'salary_structure_id' => $structureId ?? $this->structureIdFor($employer, $scale),
            'currency_code' => $scale->currency_code,
            'basic_salary' => $amount,
            'effective_from' => $from->toDateString(),
            'effective_to' => $to?->toDateString(),
            'salary_scale_id' => $scale->id,
            'salary_grade' => $grade,
            'salary_step' => $step,
            'change_reason' => $reason,
        ];

        $sameDay = $to === null
            ? $employer->compensations()->whereDate('effective_from', $from)->whereNull('effective_to')->latest('id')->first()
            : null;

        if ($sameDay) {
            $sameDay->update($attributes);

            return $sameDay;
        }

        return $employer->compensations()->create($attributes);
    }

    /**
     * Move every eligible employee whose increment month this is up one step, from the first of the month.
     * Safe to run every day: an employee moves at most once per increment month.
     *
     * @return array{incremented: int, held: int}
     */
    public function processIncrements(CarbonInterface $today): array
    {
        $result = ['incremented' => 0, 'held' => 0];

        if ($this->settings->progression_frozen) {
            return $result;
        }

        $incrementDate = $today->copy()->startOfMonth();
        $scale = SalaryScale::inForceOn($incrementDate);

        if (! $scale) {
            return $result;
        }

        $this->onScaleEmployees(applySkipList: true)
            ->whereDate('hire_date', '<', $incrementDate)
            ->where(fn (Builder $query) => $query->whereNull('last_increment_on')->orWhereDate('last_increment_on', '<', $incrementDate))
            ->with('activeActing')
            ->get()
            ->filter(fn (Employer $employer): bool => $this->incrementMonthFor($employer) === $incrementDate->month)
            ->each(function (Employer $employer) use ($scale, $incrementDate, &$result): void {
                if ($employer->salary_step >= $scale->max_step || ($this->settings->skip_acting && $employer->activeActing)) {
                    $result['held']++;

                    return;
                }

                $this->increment($employer, $incrementDate);
                $result['incremented']++;
            });

        return $result;
    }

    /** Move one employee up a step. During an acting appointment or suspension only the substantive step moves; that pay carries on and the new step is paid when it ends. */
    public function increment(Employer $employer, CarbonInterface $incrementDate): void
    {
        DB::transaction(function () use ($employer, $incrementDate): void {
            $step = $employer->salary_step + 1;

            $employer->update(['salary_step' => $step, 'last_increment_on' => $incrementDate->toDateString()]);

            if (! $this->hasTemporaryActionInEffect($employer)) {
                $this->payScaleAmount($employer, $employer->salary_grade, $step, $incrementDate, CompensationReason::Increment);
            }
        });
    }

    /**
     * Pay every employee on the scale the revised scale's amount for their grade and step from its start date.
     *
     * @return int How many employees got a new salary.
     */
    public function applyRevision(SalaryScale $scale): int
    {
        $count = 0;

        $this->onScaleEmployees()->get()->each(function (Employer $employer) use ($scale, &$count): void {
            $amount = $scale->monthlyAmountFor($employer->salary_grade, $employer->salary_step);

            if ($amount === null || $this->hasTemporaryActionInEffect($employer)) {
                return;
            }

            $current = $employer->compensations()->latest('effective_from')->latest('id')->first();

            if ($current && $current->salary_scale_id === $scale->id && (float) $current->basic_salary === $amount) {
                return;
            }

            $from = $current && $current->effective_from->gt($scale->effective_from) ? $current->effective_from : $scale->effective_from;

            $this->payScaleAmount($employer, $employer->salary_grade, $employer->salary_step, $from, CompensationReason::ScaleRevision);
            $count++;
        });

        $scale->update(['applied_at' => now()]);

        return $count;
    }

    /** Apply the newest scale that has started and not yet been applied; older unapplied ones are superseded. */
    public function applyDueRevisions(CarbonInterface $today): int
    {
        $due = SalaryScale::query()
            ->whereNull('applied_at')
            ->whereDate('effective_from', '<=', $today)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        if ($due->isEmpty()) {
            return 0;
        }

        $latest = $due->shift();
        $due->each(fn (SalaryScale $superseded) => $superseded->update(['applied_at' => now()]));

        if (SalaryScale::inForceOn($today)?->isNot($latest)) {
            $latest->update(['applied_at' => now()]);

            return 0;
        }

        return $this->applyRevision($latest);
    }

    /** @return Builder<Employer> */
    private function onScaleEmployees(bool $applySkipList = false): Builder
    {
        $skipStatusIds = $applySkipList ? $this->settings->skip_employment_status_ids : [];

        return Employer::query()
            ->where('pay_basis', PayBasis::Scale)
            ->whereNotNull('salary_grade')
            ->whereNotNull('salary_step')
            ->where(fn (Builder $query) => $query
                ->whereNull('employment_status_id')
                ->orWhereHas('employmentStatus', fn (Builder $status) => $status->whereNotIn('code', self::LEFT_STATUS_CODES)))
            ->when($skipStatusIds !== [], fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->whereNull('employment_status_id')
                ->orWhereNotIn('employment_status_id', $skipStatusIds)));
    }

    public function hasTemporaryActionInEffect(Employer $employer): bool
    {
        return $employer->employmentActions()->where('status', EmploymentActionStatus::InEffect)->exists();
    }

    private function structureIdFor(Employer $employer, SalaryScale $scale): int
    {
        return $scale->salary_structure_id
            ?? $employer->compensations()->latest('effective_from')->value('salary_structure_id')
            ?? SalaryStructure::where('is_active', true)->orderBy('id')->value('id')
            ?? throw new LogicException('Create an active salary structure (Payroll & Compensation → Salary Structures) before paying from the salary scale.');
    }
}
