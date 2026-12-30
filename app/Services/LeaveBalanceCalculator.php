<?php

namespace App\Services;

use App\Enums\LeaveAccrualStartRule;
use App\Enums\LeaveAccrualUnit;
use App\Enums\LeaveLedgerEntryType;
use App\Enums\LeaveRequestStatus;
use App\Models\Employer;
use App\Models\LeaveLedgerEntry;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Settings\LeaveTrackingSettings;
use App\Settings\LongServiceLeaveSettings;
use Carbon\Carbon;

class LeaveBalanceCalculator
{
    public function __construct(private LongServiceLeaveSettings $longService, private LeaveTrackingSettings $tracking) {}

    /**
     * Compute the leave balance for an employee and leave type in their current leave year.
     *
     * Returns:
     *   - minutes:  net available (accrued + carried + adjusted - used)
     *   - days:     same in days
     *   - accrued:  total accrued minutes for current period, including long_service
     *   - long_service: extra annual leave minutes for long service
     *   - carried:  unused minutes brought in from the previous leave year, less any that have expired
     *   - adjusted: minutes HR added or took away in the ledger (negative when taken away)
     *   - used:     minutes from FinalApproved requests in current period
     *   - pending:  minutes from in-flight requests (not yet deducted)
     */
    public function getBalance(Employer $employee, int $leaveTypeId): array
    {
        $zero = ['minutes' => 0, 'days' => 0.0, 'accrued' => 0, 'long_service' => 0, 'carried' => 0, 'adjusted' => 0, 'used' => 0, 'pending' => 0];

        $policy = LeavePolicy::resolveFor($employee->ministry_id, $leaveTypeId);

        if (! $policy || ! $policy->accrual_enabled) {
            return $zero;
        }

        $periodStart = $this->resolvePeriodStart($employee, $policy, Carbon::today());

        if (! $periodStart) {
            return $zero;
        }

        $figures = $this->periodFigures($employee, $policy, $periodStart, $this->carriedInto($employee, $policy, $periodStart));

        $pending = (int) LeaveRequest::where('employer_id', $employee->id)
            ->where('leave_type_id', $leaveTypeId)
            ->whereIn('status', [
                LeaveRequestStatus::Submitted->value,
                LeaveRequestStatus::ManagerApproved->value,
                LeaveRequestStatus::HrApproved->value,
            ])
            ->sum('duration_minutes');

        return [
            ...$figures,
            'days' => round($figures['minutes'] / 480, 2),
            'pending' => $pending,
        ];
    }

    /** Whether the employee has a balance for the leave type that can be worked out. */
    public function hasBalance(Employer $employee, int $leaveTypeId): bool
    {
        $policy = LeavePolicy::resolveFor($employee->ministry_id, $leaveTypeId);

        return $policy !== null && $policy->accrual_enabled && $this->resolvePeriodStart($employee, $policy, Carbon::today()) !== null;
    }

    /**
     * What was earned, brought in and used in one leave year: so far when no end is given, otherwise as it stood when
     * the year ended.
     *
     * @param  Carbon|null  $nextStart  First day of the following leave year
     * @return array{minutes: int, accrued: int, long_service: int, carried: int, adjusted: int, used: int}
     */
    private function periodFigures(Employer $employee, LeavePolicy $policy, Carbon $start, int $carried, ?Carbon $nextStart = null): array
    {
        $lastDay = $nextStart ? $nextStart->copy()->subDay() : Carbon::today();

        $longService = $start->isAfter($lastDay) ? 0 : $this->longServiceMinutes($employee, $policy, $lastDay);
        $earnsFrom = $employee->hire_date?->isAfter($start) ? Carbon::parse($employee->hire_date)->startOfDay() : $start;
        $accrued = $this->computeAccrued($policy, $earnsFrom, $nextStart ?? $lastDay) + $longService;
        $used = $this->usedMinutes($employee, $policy, $start, $nextStart);
        $adjusted = $this->adjustedMinutes($employee, $policy->leave_type_id, $start, $lastDay);

        $expiresOn = $carried > 0 ? $this->carryoverExpiry($policy, $start) : null;

        // Carried days are used first; whatever is left of them is gone after the expiry date.
        if ($expiresOn && $lastDay->isAfter($expiresOn)) {
            $carried = min($carried, $this->usedMinutes($employee, $policy, $start, $expiresOn->copy()->addDay()));
        }

        return [
            'minutes' => $accrued + $carried + $adjusted - $used,
            'accrued' => $accrued,
            'long_service' => $longService,
            'carried' => $carried,
            'adjusted' => $adjusted,
            'used' => $used,
        ];
    }

    /**
     * Unused leave brought into the leave year starting on the given day, up to the policy's limit. Looks back as far
     * as leave has been recorded, because days carried into an earlier year count towards what was left of it.
     */
    private function carriedInto(Employer $employee, LeavePolicy $policy, Carbon $start): int
    {
        if (! $policy->carryover_enabled) {
            return 0;
        }

        $years = [];

        while ($start->toDateString() > $this->tracking->since && ($previous = $this->previousPeriodStart($employee, $policy, $start))) {
            array_unshift($years, [$previous, $start]);
            $start = $previous;
        }

        $limit = $policy->carryover_cap === null ? PHP_INT_MAX : (int) round($policy->carryover_cap * 480);
        $carried = 0;

        foreach ($years as [$from, $nextStart]) {
            $carried = max(0, min($limit, $this->periodFigures($employee, $policy, $from, $carried, $nextStart)['minutes']));
        }

        return $carried;
    }

    /** The start of the leave year before this one, or null when the employee had none. */
    private function previousPeriodStart(Employer $employee, LeavePolicy $policy, Carbon $start): ?Carbon
    {
        if ($employee->hire_date && $employee->hire_date->toDateString() >= $start->toDateString()) {
            return null;
        }

        $previous = $this->resolvePeriodStart($employee, $policy, $start->copy()->subDay());

        return $previous?->isBefore($start) ? $previous : null;
    }

    /** The last day carried leave can be used in the leave year, or null when it does not expire. */
    private function carryoverExpiry(LeavePolicy $policy, Carbon $start): ?Carbon
    {
        if (! $policy->carryover_expiry_date) {
            return null;
        }

        $expiresOn = $this->dateIn($policy->carryover_expiry_date, $start->year);

        return $expiresOn->isBefore($start) ? $this->dateIn($policy->carryover_expiry_date, $start->year + 1) : $expiresOn;
    }

    /** Approved leave starting in the period; without an end, everything booked from its start on. */
    private function usedMinutes(Employer $employee, LeavePolicy $policy, Carbon $from, ?Carbon $before = null): int
    {
        return (int) LeaveRequest::query()
            ->where('employer_id', $employee->id)
            ->where('leave_type_id', $policy->leave_type_id)
            ->where('status', LeaveRequestStatus::FinalApproved->value)
            ->where('start_at', '>=', $from)
            ->when($before, fn ($query) => $query->where('start_at', '<', $before))
            ->sum('duration_minutes');
    }

    /**
     * Adjustments and expiries in the ledger for one leave year, up to its last day (or today). The other ledger entries are history only:
     * what they record is already worked out from the policy and the leave requests.
     */
    private function adjustedMinutes(Employer $employee, int $leaveTypeId, Carbon $periodStart, Carbon $lastDay): int
    {
        $entries = LeaveLedgerEntry::query()
            ->where('employer_id', $employee->id)
            ->where('leave_type_id', $leaveTypeId)
            ->whereIn('entry_type', [LeaveLedgerEntryType::Adjustment, LeaveLedgerEntryType::Expiry])
            ->whereDate('occurred_on', '>=', $periodStart->min($lastDay))
            ->whereDate('occurred_on', '<=', $lastDay)
            ->get();

        return (int) $entries->sum(fn (LeaveLedgerEntry $entry): int => $entry->entry_type === LeaveLedgerEntryType::Expiry
            ? -abs($entry->amount_minutes)
            : $entry->amount_minutes);
    }

    /**
     * Extra annual leave for long unbroken service, on top of the policy and its yearly cap.
     */
    private function longServiceMinutes(Employer $employee, LeavePolicy $policy, Carbon $on): int
    {
        if (! $employee->hire_date || ! $policy->leaveType?->isAnnual()) {
            return 0;
        }

        $reachedOn = $employee->hire_date->copy()->startOfDay()->addYears($this->longService->years);

        return $reachedOn->isAfter($on) ? 0 : (int) round($this->longService->extra_days * 480);
    }

    /**
     * The start of the leave year the given day falls in. Leave years renew every year, on the anniversary of the
     * hiring date or the end of probation, or on a fixed date. Before the first one starts, its start is returned.
     */
    private function resolvePeriodStart(Employer $employee, LeavePolicy $policy, Carbon $on): ?Carbon
    {
        return match ($policy->accrual_start_rule) {
            LeaveAccrualStartRule::HireDate => $employee->hire_date
                ? $this->currentAnniversary(Carbon::parse($employee->hire_date), $on)
                : null,

            LeaveAccrualStartRule::AfterProbation => $employee->probation_period_end_date
                ? $this->currentAnniversary(Carbon::parse($employee->probation_period_end_date), $on)
                : null,

            LeaveAccrualStartRule::FixedDate => $policy->accrual_start_month_day
                ? $this->resolveFixedDate($policy->accrual_start_month_day, $on)
                : null,

            default => null,
        };
    }

    /**
     * The most recent anniversary of a date, on or before the given day; the date itself while it is still ahead.
     */
    private function currentAnniversary(Carbon $date, Carbon $on): Carbon
    {
        $date = $date->copy()->startOfDay();

        if ($date->isAfter($on)) {
            return $date;
        }

        $anniversary = $date->copy()->addYearsNoOverflow($on->year - $date->year);

        return $anniversary->isAfter($on) ? $date->copy()->addYearsNoOverflow($on->year - $date->year - 1) : $anniversary;
    }

    /**
     * Parse MM-DD into a Carbon date for the given day's year, or the year before.
     */
    private function resolveFixedDate(string $monthDay, Carbon $on): Carbon
    {
        $date = $this->dateIn($monthDay, $on->year);

        return $date->isAfter($on) ? $this->dateIn($monthDay, $on->year - 1) : $date;
    }

    private function dateIn(string $monthDay, int $year): Carbon
    {
        [$month, $day] = explode('-', $monthDay);

        return Carbon::createFromDate($year, (int) $month, (int) $day)->startOfDay();
    }

    /**
     * Compute how many minutes the employee has accrued in the leave year by the given day.
     */
    private function computeAccrued(LeavePolicy $policy, Carbon $periodStart, Carbon $on): int
    {
        $rate = (float) $policy->accrual_rate;

        if (! $rate || $periodStart->isAfter($on)) {
            return 0;
        }

        $minutes = match ($policy->accrual_unit) {
            LeaveAccrualUnit::DayPerYear => (int) round($rate * 480),
            LeaveAccrualUnit::HourPerYear => (int) round($rate * 60),
            LeaveAccrualUnit::DayPerMonth => (int) round($rate * 480 * min(12, (int) $periodStart->diffInMonths($on))),
            LeaveAccrualUnit::HourPerMonth => (int) round($rate * 60 * min(12, (int) $periodStart->diffInMonths($on))),
            default => 0,
        };

        return $this->applyAnnualCap($minutes, $policy);
    }

    /**
     * Cap accrued minutes by the policy's annual_cap (if set).
     */
    private function applyAnnualCap(int $minutes, LeavePolicy $policy): int
    {
        if ($policy->annual_cap === null) {
            return $minutes;
        }

        return min($minutes, (int) round($policy->annual_cap * 480));
    }
}
