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
use App\Settings\LongServiceLeaveSettings;
use Carbon\Carbon;

class LeaveBalanceCalculator
{
    public function __construct(private LongServiceLeaveSettings $longService) {}

    /**
     * Compute the leave balance for an employee and leave type.
     *
     * Returns:
     *   - minutes:  net available (accrued + adjusted - used)
     *   - days:     same in days
     *   - accrued:  total accrued minutes for current period, including long_service
     *   - long_service: extra annual leave minutes for long service
     *   - adjusted: minutes HR added or took away in the ledger (negative when taken away)
     *   - used:     minutes from FinalApproved requests in current period
     *   - pending:  minutes from in-flight requests (not yet deducted)
     */
    public function getBalance(Employer $employee, int $leaveTypeId): array
    {
        $zero = ['minutes' => 0, 'days' => 0.0, 'accrued' => 0, 'long_service' => 0, 'adjusted' => 0, 'used' => 0, 'pending' => 0];

        $policy = LeavePolicy::resolveFor($employee->ministry_id, $leaveTypeId);

        if (! $policy || ! $policy->accrual_enabled) {
            return $zero;
        }

        $periodStart = $this->resolvePeriodStart($employee, $policy);

        if (! $periodStart) {
            return $zero;
        }

        $longService = $periodStart->isAfter(Carbon::today()) ? 0 : $this->longServiceMinutes($employee, $policy);
        $accrued = $this->computeAccrued($policy, $periodStart) + $longService;

        $used = (int) LeaveRequest::where('employer_id', $employee->id)
            ->where('leave_type_id', $leaveTypeId)
            ->where('status', LeaveRequestStatus::FinalApproved->value)
            ->where('start_at', '>=', $periodStart)
            ->sum('duration_minutes');

        $pending = (int) LeaveRequest::where('employer_id', $employee->id)
            ->where('leave_type_id', $leaveTypeId)
            ->whereIn('status', [
                LeaveRequestStatus::Submitted->value,
                LeaveRequestStatus::ManagerApproved->value,
                LeaveRequestStatus::HrApproved->value,
            ])
            ->sum('duration_minutes');

        $adjusted = $this->adjustedMinutes($employee, $leaveTypeId, $periodStart);
        $available = $accrued + $adjusted - $used;

        return [
            'minutes' => $available,
            'days' => round($available / 480, 2),
            'accrued' => $accrued,
            'long_service' => $longService,
            'adjusted' => $adjusted,
            'used' => $used,
            'pending' => $pending,
        ];
    }

    /** Whether the employee has a balance for the leave type that can be worked out. */
    public function hasBalance(Employer $employee, int $leaveTypeId): bool
    {
        $policy = LeavePolicy::resolveFor($employee->ministry_id, $leaveTypeId);

        return $policy !== null && $policy->accrual_enabled && $this->resolvePeriodStart($employee, $policy) !== null;
    }

    /**
     * Adjustments and expiries in the ledger for the current period. The other ledger entries are history only:
     * what they record is already worked out from the policy and the leave requests.
     */
    private function adjustedMinutes(Employer $employee, int $leaveTypeId, Carbon $periodStart): int
    {
        $entries = LeaveLedgerEntry::query()
            ->where('employer_id', $employee->id)
            ->where('leave_type_id', $leaveTypeId)
            ->whereIn('entry_type', [LeaveLedgerEntryType::Adjustment, LeaveLedgerEntryType::Expiry])
            ->whereDate('occurred_on', '>=', $periodStart->min(Carbon::today()))
            ->whereDate('occurred_on', '<=', Carbon::today())
            ->get();

        return (int) $entries->sum(fn (LeaveLedgerEntry $entry): int => $entry->entry_type === LeaveLedgerEntryType::Expiry
            ? -abs($entry->amount_minutes)
            : $entry->amount_minutes);
    }

    /**
     * Extra annual leave for long unbroken service, on top of the policy and its yearly cap.
     */
    private function longServiceMinutes(Employer $employee, LeavePolicy $policy): int
    {
        if (! $employee->hire_date || ! $policy->leaveType?->isAnnual()) {
            return 0;
        }

        $reachedOn = $employee->hire_date->copy()->startOfDay()->addYears($this->longService->years);

        return $reachedOn->isAfter(Carbon::today()) ? 0 : (int) round($this->longService->extra_days * 480);
    }

    /**
     * Determine the start of the current accrual period.
     */
    private function resolvePeriodStart(Employer $employee, LeavePolicy $policy): ?Carbon
    {
        $today = Carbon::today();

        return match ($policy->accrual_start_rule) {
            LeaveAccrualStartRule::HireDate => $employee->hire_date
                ? $this->currentAnniversary(Carbon::parse($employee->hire_date), $today)
                : null,

            LeaveAccrualStartRule::AfterProbation => $employee->probation_period_end_date
                ? Carbon::parse($employee->probation_period_end_date)
                : null,

            LeaveAccrualStartRule::FixedDate => $policy->accrual_start_month_day
                ? $this->resolveFixedDate($policy->accrual_start_month_day, $today)
                : null,

            default => null,
        };
    }

    /**
     * Given a hire date, return the most recent anniversary on or before today.
     */
    private function currentAnniversary(Carbon $hireDate, Carbon $today): Carbon
    {
        $anniversary = $hireDate->copy()->year($today->year);

        if ($anniversary->isAfter($today)) {
            $anniversary->subYear();
        }

        return $anniversary;
    }

    /**
     * Parse MM-DD into a Carbon date for the current (or previous) year.
     */
    private function resolveFixedDate(string $monthDay, Carbon $today): Carbon
    {
        [$month, $day] = explode('-', $monthDay);
        $date = Carbon::createFromDate($today->year, (int) $month, (int) $day)->startOfDay();

        if ($date->isAfter($today)) {
            $date->subYear();
        }

        return $date;
    }

    /**
     * Compute how many minutes the employee has accrued in the current period.
     */
    private function computeAccrued(LeavePolicy $policy, Carbon $periodStart): int
    {
        $today = Carbon::today();
        $rate = (float) $policy->accrual_rate;

        if (! $rate || $periodStart->isAfter($today)) {
            return 0;
        }

        $minutes = match ($policy->accrual_unit) {
            LeaveAccrualUnit::DayPerYear => (int) round($rate * 480),
            LeaveAccrualUnit::HourPerYear => (int) round($rate * 60),
            LeaveAccrualUnit::DayPerMonth => (int) round($rate * 480 * min(12, (int) $periodStart->diffInMonths($today))),
            LeaveAccrualUnit::HourPerMonth => (int) round($rate * 60 * min(12, (int) $periodStart->diffInMonths($today))),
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
