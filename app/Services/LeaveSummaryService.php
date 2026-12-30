<?php

namespace App\Services;

use App\Enums\AttendanceEventType;
use App\Enums\LeaveRequestStatus;
use App\Models\AttendanceEvent;
use App\Models\Employer;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything someone needs to see about an employee's leave at a glance:
 * balances per leave type, what is in flight, recent history and who else is away.
 */
class LeaveSummaryService
{
    /** Statuses of a request that is still waiting on someone. */
    public const OPEN_STATUSES = [
        LeaveRequestStatus::Submitted->value,
        LeaveRequestStatus::ManagerApproved->value,
        LeaveRequestStatus::HrApproved->value,
    ];

    /** @var array<int, Collection<int, array<string, mixed>>> Balances already worked out, by employee. */
    private array $balancesByEmployee = [];

    public function __construct(private LeaveBalanceCalculator $calculator) {}

    /**
     * One row per leave type that has a balance or was taken this year.
     *
     * @return Collection<int, array{type_id: int, name: string, unit: string, tracked: bool, earned: float, long_service: float, carried: float, adjusted: float, used: float, pending: float, available: float, taken_this_year: float, is_annual: bool}>
     */
    public function balances(Employer $employee): Collection
    {
        return $this->balancesByEmployee[$employee->id] ??= $this->computeBalances($employee);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function computeBalances(Employer $employee): Collection
    {
        $takenThisYear = LeaveRequest::query()
            ->where('employer_id', $employee->id)
            ->where('status', LeaveRequestStatus::FinalApproved->value)
            ->whereYear('start_at', today()->year)
            ->selectRaw('leave_type_id, sum(duration_minutes) as minutes')
            ->groupBy('leave_type_id')
            ->pluck('minutes', 'leave_type_id');

        $annualTypeId = $this->annualLeaveTypeId($employee);

        return LeaveType::query()->orderBy('id')->get()
            ->map(function (LeaveType $type) use ($employee, $takenThisYear, $annualTypeId): ?array {
                $policy = LeavePolicy::resolveFor($employee->ministry_id, $type->id);
                $tracked = (bool) $policy?->accrual_enabled;
                $taken = (int) ($takenThisYear[$type->id] ?? 0);

                if (! $tracked && $taken === 0) {
                    return null;
                }

                $balance = $tracked ? $this->calculator->getBalance($employee, $type->id) : ['accrued' => 0, 'long_service' => 0, 'carried' => 0, 'adjusted' => 0, 'used' => 0, 'pending' => 0, 'minutes' => 0];
                $unit = $type->default_unit === 'HOUR' ? 'hours' : 'days';

                return [
                    'type_id' => $type->id,
                    'name' => $type->getTranslation('name', 'en'),
                    'unit' => $unit,
                    'tracked' => $tracked,
                    'earned' => $this->inUnit($balance['accrued'], $unit),
                    'long_service' => $this->inUnit($balance['long_service'], $unit),
                    'carried' => $this->inUnit($balance['carried'], $unit),
                    'adjusted' => $this->inUnit($balance['adjusted'], $unit),
                    'used' => $this->inUnit($balance['used'], $unit),
                    'pending' => $this->inUnit($balance['pending'], $unit),
                    'available' => $this->inUnit($balance['minutes'], $unit),
                    'taken_this_year' => $this->inUnit($taken, $unit),
                    'is_annual' => $type->id === $annualTypeId,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * The employee's annual (vacation) leave: the tracked leave type named "annual" or "vacation",
     * otherwise the first tracked leave type counted in days.
     */
    public function annualLeave(Employer $employee): ?array
    {
        return $this->balances($employee)->firstWhere('is_annual', true);
    }

    /**
     * The balance of the request's leave type, and what is left once it is approved.
     *
     * @return array{balance: ?array, unit: string, this_request: float, other_pending: float, left_after: ?float, exceeds: bool, left_after_all: ?float}
     */
    public function impactOf(LeaveRequest $request): array
    {
        $balance = $this->balances($request->employer)->firstWhere('type_id', $request->leave_type_id);
        $unit = $balance['unit'] ?? ($request->leaveType?->default_unit === 'HOUR' ? 'hours' : 'days');
        $thisRequest = $this->inUnit((int) $request->duration_minutes, $unit);
        $isOpen = in_array($request->status, self::OPEN_STATUSES, true);
        $otherPending = max(0, ($balance['pending'] ?? 0) - ($isOpen ? $thisRequest : 0));
        $leftAfter = ($balance['tracked'] ?? false) ? round($balance['available'] - ($isOpen ? $thisRequest : 0), 1) : null;

        return [
            'balance' => $balance,
            'unit' => $unit,
            'this_request' => $thisRequest,
            'other_pending' => round($otherPending, 1),
            'left_after' => $leftAfter,
            'exceeds' => $leftAfter !== null && $leftAfter < 0,
            'left_after_all' => $leftAfter !== null ? round($leftAfter - $otherPending, 1) : null,
        ];
    }

    /**
     * Open requests first, then the most recent others, up to the limit (open ones are never cut).
     *
     * @return Collection<int, LeaveRequest>
     */
    public function recentRequests(Employer $employee, int $limit = 5, ?int $exceptId = null): Collection
    {
        $base = fn (): Builder => LeaveRequest::query()
            ->with('leaveType')
            ->where('employer_id', $employee->id)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId));

        $open = $base()->whereIn('status', self::OPEN_STATUSES)->orderBy('start_at')->get();
        $others = $base()->whereNotIn('status', self::OPEN_STATUSES)->latest('start_at')->limit(max(0, $limit - $open->count()))->get();

        return $open->concat($others);
    }

    /**
     * Colleagues in the same office (unit, department, or ministry office) who are on leave or have asked for leave
     * that overlaps the given dates.
     *
     * @return Collection<int, LeaveRequest>
     */
    public function colleaguesAway(Employer $employee, Carbon|string $from, Carbon|string $to): Collection
    {
        return LeaveRequest::query()
            ->with(['employer.position', 'leaveType'])
            ->whereIn('employer_id', $this->colleaguesQuery($employee)->select('id'))
            ->whereIn('status', [...self::OPEN_STATUSES, LeaveRequestStatus::FinalApproved->value])
            ->where('start_at', '<=', Carbon::parse($to)->endOfDay())
            ->where('end_at', '>=', Carbon::parse($from)->startOfDay())
            ->orderBy('start_at')
            ->get();
    }

    /**
     * Who in the employee's unit or department is in the office today, away on leave, or not yet clocked in.
     *
     * @return array{in: Collection<int, Employer>, away: Collection<int, Employer>, not_in: Collection<int, Employer>, unit: string}
     */
    public function officeToday(Employer $employee): array
    {
        $people = $this->colleaguesQuery($employee, includeSelf: true)->with('position')->orderBy('full_name->en')->get();

        $onLeave = LeaveRequest::query()
            ->whereIn('employer_id', $people->modelKeys())
            ->where('status', LeaveRequestStatus::FinalApproved->value)
            ->where('start_at', '<=', today()->endOfDay())
            ->where('end_at', '>=', today()->startOfDay())
            ->with('leaveType')
            ->get()
            ->keyBy('employer_id');

        $lastEvent = AttendanceEvent::query()
            ->whereIn('employer_id', $people->modelKeys())
            ->whereDate('event_at', today())
            ->where('is_valid', true)
            ->orderBy('event_at')
            ->get()
            ->groupBy('employer_id')
            ->map(fn (Collection $events) => $events->last()->event_type);

        $away = $people->filter(fn (Employer $person): bool => $onLeave->has($person->id))
            ->each(fn (Employer $person) => $person->setAttribute('away_reason', $onLeave[$person->id]->leaveType?->getTranslation('name', 'en') ?? 'On leave'));
        $in = $people->reject(fn (Employer $person): bool => $onLeave->has($person->id))
            ->filter(fn (Employer $person): bool => ($lastEvent[$person->id] ?? null) === AttendanceEventType::In->value);
        $notIn = $people->reject(fn (Employer $person): bool => $onLeave->has($person->id) || $in->contains($person));

        return [
            'in' => $in->values(),
            'away' => $away->values(),
            'not_in' => $notIn->values(),
            'unit' => $employee->unit?->displayName() ?? $employee->workplace() ?? 'Your team',
        ];
    }

    /** Active employees in the same unit, or else the same department, or else the same ministry office. */
    public function colleaguesQuery(Employer $employee, bool $includeSelf = false): Builder
    {
        return Employer::query()
            ->where('ministry_id', $employee->ministry_id)
            ->when($employee->unit_id, fn (Builder $query) => $query->where('unit_id', $employee->unit_id))
            ->when($employee->department_id, fn (Builder $query) => $query->where('department_id', $employee->department_id))
            ->when(! $employee->department_id, fn (Builder $query) => $query->whereNull('department_id'))
            ->when(! $includeSelf, fn (Builder $query) => $query->whereKeyNot($employee->id))
            ->whereDoesntHave('employmentStatus', fn (Builder $query) => $query->whereIn('code', DefaultManagerService::INACTIVE_STATUS_CODES));
    }

    private function annualLeaveTypeId(Employer $employee): ?int
    {
        $tracked = LeaveType::query()->orderBy('id')->get()
            ->filter(fn (LeaveType $type): bool => (bool) LeavePolicy::resolveFor($employee->ministry_id, $type->id)?->accrual_enabled);

        return ($tracked->first(fn (LeaveType $type): bool => $type->isAnnual())
            ?? $tracked->firstWhere('default_unit', '!=', 'HOUR'))?->id;
    }

    private function inUnit(int $minutes, string $unit): float
    {
        return round($minutes / ($unit === 'hours' ? 60 : 480), 1);
    }
}
