<?php

namespace App\Filament\Employee\Pages;

use App\Enums\AttendanceEventType;
use App\Enums\LeaveRequestStatus;
use App\Models\AttendanceEvent;
use App\Models\Employer;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Services\LeaveSummaryService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The employee's home page: who they are, their annual leave, their recent requests and who is in today.
 * Managers also get a "To do" section at the top with what is waiting on them.
 */
class Dashboard extends Page
{
    protected string $view = 'filament.employee.pages.dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Home;

    protected static ?int $navigationSort = -2;

    protected static ?string $title = 'Dashboard';

    public function getHeading(): string|Htmlable
    {
        return '';
    }

    private function employee(): Employer
    {
        return auth()->guard('employer')->user()->loadMissing(['position', 'unit', 'department', 'ministry']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $employee = $this->employee();
        $summary = app(LeaveSummaryService::class);

        return [
            'employee' => $employee,
            'greeting' => match (true) {
                now()->hour < 12 => 'Good morning',
                now()->hour < 17 => 'Good afternoon',
                default => 'Good evening',
            },
            'clock' => $this->clockStatus($employee),
            'annual' => $summary->annualLeave($employee),
            'balances' => $summary->balances($employee)->reject(fn (array $row): bool => $row['is_annual']),
            'requests' => $summary->recentRequests($employee, 5),
            'office' => $summary->officeToday($employee),
            'holidays' => Holiday::query()->whereDate('date', '>=', today())->whereDate('date', '<=', today()->addYear())->orderBy('date')->limit(6)->get(),
            'manager' => $this->managerData($employee),
        ];
    }

    /**
     * @return array{clocked_in: bool, since: ?string, on_leave: ?string}
     */
    private function clockStatus(Employer $employee): array
    {
        $events = AttendanceEvent::query()
            ->where('employer_id', $employee->id)
            ->whereDate('event_at', today())
            ->where('is_valid', true)
            ->orderBy('event_at')
            ->get();

        $onLeave = LeaveRequest::query()
            ->where('employer_id', $employee->id)
            ->where('status', LeaveRequestStatus::FinalApproved->value)
            ->where('start_at', '<=', today()->endOfDay())
            ->where('end_at', '>=', today()->startOfDay())
            ->with('leaveType')
            ->first();

        return [
            'clocked_in' => $events->last()?->event_type === AttendanceEventType::In->value,
            'since' => $events->firstWhere('event_type', AttendanceEventType::In->value)?->event_at?->format('g:i A'),
            'on_leave' => $onLeave?->leaveType?->getTranslation('name', 'en'),
        ];
    }

    /**
     * What a manager needs to act on. Null for employees who manage nobody and have nothing waiting.
     *
     * @return array<string, mixed>|null
     */
    private function managerData(Employer $employee): ?array
    {
        $managerIds = [$employee->id, ...$employee->coveredEmployerIds()];
        $team = Employer::query()
            ->whereIn('manager_id', $managerIds)
            ->whereKeyNot($employee->id)
            ->with('position')
            ->get();

        $leaveApprovals = TeamLeaveApprovals::awaitingQuery($employee);
        $actionApprovals = TeamApprovals::awaitingQuery($employee);
        $leaveCount = $leaveApprovals->count();
        $actionCount = $actionApprovals->count();
        $hiringApprovals = HiringApprovals::awaitingQuery($employee);
        $hiringCount = $hiringApprovals->count();

        if ($team->isEmpty() && $leaveCount === 0 && $actionCount === 0 && $hiringCount === 0) {
            return null;
        }

        $teamIds = $team->modelKeys();
        $teamLeave = fn (): Builder => LeaveRequest::query()
            ->whereIn('employer_id', $teamIds)
            ->with(['employer', 'leaveType']);

        return [
            'team_size' => $team->count(),
            'leave_count' => $leaveCount,
            'leave_waiting' => (clone $leaveApprovals)->with(['employer', 'leaveType'])->orderBy('start_at')->limit(5)->get(),
            'action_count' => $actionCount,
            'action_waiting' => (clone $actionApprovals)->with('employer')->oldest()->limit(5)->get(),
            'hiring_count' => $hiringCount,
            'hiring_waiting' => (clone $hiringApprovals)->with(['jobPosition', 'approvals'])->oldest()->limit(5)->get(),
            'away_today' => $teamLeave()
                ->where('status', LeaveRequestStatus::FinalApproved->value)
                ->where('start_at', '<=', today()->endOfDay())
                ->where('end_at', '>=', today()->startOfDay())
                ->get(),
            'upcoming' => $teamLeave()
                ->whereIn('status', [...LeaveSummaryService::OPEN_STATUSES, LeaveRequestStatus::FinalApproved->value])
                ->whereBetween('start_at', [today()->addDay()->startOfDay(), today()->addDays(14)->endOfDay()])
                ->orderBy('start_at')
                ->limit(6)
                ->get(),
            'reminders' => $this->reminders($team),
            'leave_url' => TeamLeaveApprovals::getUrl(),
            'actions_url' => TeamApprovals::getUrl(),
            'hiring_url' => HiringApprovals::getUrl(),
        ];
    }

    /**
     * Upcoming dates the manager should act on: probation reviews and contracts ending.
     *
     * @param  Collection<int, Employer>  $team
     * @return Collection<int, array{employee: Employer, label: string, date: Carbon, tone: string}>
     */
    private function reminders(Collection $team): Collection
    {
        $soon = today()->addDays(60);

        return $team
            ->flatMap(fn (Employer $member): array => array_filter([
                $member->probation_period_end_date?->between(today(), $soon)
                    ? ['employee' => $member, 'label' => 'Probation ends', 'date' => $member->probation_period_end_date, 'tone' => 'info'] : null,
                $member->contract_expiry_date?->between(today(), $soon)
                    ? ['employee' => $member, 'label' => 'Contract ends', 'date' => $member->contract_expiry_date, 'tone' => 'warning'] : null,
            ]))
            ->sortBy('date')
            ->values();
    }
}
