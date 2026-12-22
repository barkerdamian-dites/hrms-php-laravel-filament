<?php

use App\Enums\AttendanceEventType;
use App\Enums\LeaveAccrualStartRule;
use App\Enums\LeaveAccrualUnit;
use App\Enums\LeaveRequestStatus;
use App\Filament\Employee\Pages\Dashboard;
use App\Filament\Employee\Pages\LeaveHistory;
use App\Filament\Employee\Pages\TeamLeaveApprovals;
use App\Filament\Resources\LeaveRequestResource\Pages\ViewLeaveRequest;
use App\Models\AttendanceEvent;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\Holiday;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\User;
use App\Services\LeaveApprovalService;
use App\Services\LeaveSummaryService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2027-03-01 10:00');

    $this->active = EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->department = Department::factory()->create();
    $this->position = Position::create(['name' => ['en' => 'Officer']]);

    $this->manager = summaryStaff('Mia Manager');
    $this->employee = summaryStaff('Eve Employee', $this->manager);
    $this->colleague = summaryStaff('Carl Colleague', $this->manager);

    $this->annual = LeaveType::create(['name' => ['en' => 'Annual Leave'], 'default_unit' => 'DAY', 'is_paid' => true]);
    $this->sick = LeaveType::create(['name' => ['en' => 'Sick Leave'], 'default_unit' => 'DAY', 'is_paid' => true]);

    LeavePolicy::create([
        'leave_type_id' => $this->annual->id,
        'allow_hourly' => false,
        'allow_half_day' => true,
        'min_request_unit_minutes' => 240,
        'requires_approval' => true,
        'final_approver' => LeavePolicy::FINAL_UNIT_HEAD,
        'accrual_enabled' => true,
        'accrual_rate' => 20,
        'accrual_unit' => LeaveAccrualUnit::DayPerYear,
        'accrual_start_rule' => LeaveAccrualStartRule::HireDate,
    ]);

    $this->summary = app(LeaveSummaryService::class);
});

afterEach(fn () => Carbon::setTestNow());

function summaryStaff(string $name, ?Employer $manager = null): Employer
{
    return Employer::create([
        'full_name' => ['en' => $name],
        'genre' => 'female',
        'email' => str($name)->slug().'@example.com',
        'phone_number_1' => '+1 264 '.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => test()->department->id,
        'ministry_id' => test()->department->ministry_id,
        'position_id' => test()->position->id,
        'manager_id' => $manager?->id,
        'employment_status_id' => test()->active->id,
        'hire_date' => '2024-01-01',
    ]);
}

function summaryLeave(Employer $employee, LeaveType $type, string $from, int $days, LeaveRequestStatus $status): LeaveRequest
{
    $start = Carbon::parse($from)->startOfDay();

    $request = LeaveRequest::create([
        'employer_id' => $employee->id,
        'ministry_id' => $employee->ministry_id,
        'leave_type_id' => $type->id,
        'day_part' => 'FULL_DAY',
        'start_at' => $start,
        'end_at' => $start->copy()->addDays($days - 1)->endOfDay(),
        'duration_minutes' => $days * 480,
        'duration_days' => $days,
        'status' => LeaveRequestStatus::Submitted->value,
    ]);

    $request->forceFill(['status' => $status->value])->saveQuietly();

    return $request;
}

it('works out each leave type\'s balance, including untracked leave taken this year', function () {
    summaryLeave($this->employee, $this->annual, '2027-01-11', 5, LeaveRequestStatus::FinalApproved);
    summaryLeave($this->employee, $this->sick, '2027-02-01', 2, LeaveRequestStatus::FinalApproved);
    summaryLeave($this->employee, $this->annual, '2027-04-05', 3, LeaveRequestStatus::Submitted);

    $balances = $this->summary->balances($this->employee);

    expect($balances)->toHaveCount(2)
        ->and($balances->firstWhere('type_id', $this->annual->id))->toMatchArray([
            'tracked' => true, 'earned' => 20.0, 'used' => 5.0, 'pending' => 3.0, 'available' => 15.0, 'is_annual' => true,
        ])
        ->and($balances->firstWhere('type_id', $this->sick->id))->toMatchArray([
            'tracked' => false, 'taken_this_year' => 2.0, 'is_annual' => false,
        ]);
});

it('shows what a request does to the balance, warning when it or other waiting requests overdraw it', function () {
    summaryLeave($this->employee, $this->annual, '2027-01-11', 12, LeaveRequestStatus::FinalApproved);
    summaryLeave($this->employee, $this->annual, '2027-05-03', 4, LeaveRequestStatus::Submitted);
    $request = summaryLeave($this->employee, $this->annual, '2027-04-05', 5, LeaveRequestStatus::Submitted);

    expect($this->summary->impactOf($request))->toMatchArray([
        'this_request' => 5.0, 'other_pending' => 4.0, 'left_after' => 3.0, 'exceeds' => false, 'left_after_all' => -1.0,
    ]);

    $tooLong = summaryLeave($this->employee, $this->annual, '2027-06-07', 10, LeaveRequestStatus::Submitted);

    expect($this->summary->impactOf($tooLong))->exceeds->toBeTrue()->left_after->toBe(-2.0);
});

it('lists open requests first and keeps to five otherwise', function () {
    foreach (range(1, 6) as $month) {
        summaryLeave($this->employee, $this->sick, "2026-0{$month}-05", 1, LeaveRequestStatus::FinalApproved);
    }
    $open = summaryLeave($this->employee, $this->annual, '2027-04-05', 2, LeaveRequestStatus::Submitted);

    $recent = $this->summary->recentRequests($this->employee, 5);

    expect($recent)->toHaveCount(5)
        ->and($recent->first()->id)->toBe($open->id);
});

it('finds colleagues away on the same dates and who is in the office today', function () {
    summaryLeave($this->colleague, $this->annual, '2027-03-01', 3, LeaveRequestStatus::FinalApproved);
    AttendanceEvent::create([
        'ministry_id' => $this->manager->ministry_id,
        'employer_id' => $this->manager->id,
        'source' => 'MOBILE',
        'event_type' => AttendanceEventType::In->value,
        'event_at' => now()->setTime(8, 0),
        'is_valid' => true,
    ]);

    $away = $this->summary->colleaguesAway($this->employee, '2027-03-02', '2027-03-04');
    $office = $this->summary->officeToday($this->employee);

    expect($away->pluck('employer_id')->all())->toBe([$this->colleague->id])
        ->and($office['in']->modelKeys())->toBe([$this->manager->id])
        ->and($office['away']->modelKeys())->toBe([$this->colleague->id])
        ->and($office['not_in']->modelKeys())->toBe([$this->employee->id]);
});

it('shows approvers the leave summary in the approval dialog and on the request page', function () {
    $request = summaryLeave($this->employee, $this->annual, '2027-04-05', 5, LeaveRequestStatus::Submitted);
    app(LeaveApprovalService::class)->start($request);

    Filament::setCurrentPanel(Filament::getPanel('employee'));
    $this->actingAs($this->manager, 'employer');

    Livewire::test(TeamLeaveApprovals::class)
        ->mountAction(TestAction::make('approve')->table($request))
        ->assertActionMounted(TestAction::make('approve')->table($request));

    expect(view('filament.leave.request-summary', ['request' => $request])->render())
        ->toContain('Annual Leave balance')
        ->toContain('left if approved')
        ->toContain('Colleagues away on these dates');

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin, 'web');

    Livewire::test(ViewLeaveRequest::class, ['record' => $request->id])
        ->assertSee('Leave summary')
        ->assertSee('Eve Employee')
        ->assertSee('days available now');
});

it('shows the employee dashboard, with a management section only for managers', function () {
    $request = summaryLeave($this->employee, $this->annual, '2027-04-05', 2, LeaveRequestStatus::Submitted);
    app(LeaveApprovalService::class)->start($request);
    Filament::setCurrentPanel(Filament::getPanel('employee'));

    $this->actingAs($this->employee, 'employer');
    Livewire::test(Dashboard::class)
        ->assertSee('Eve Employee')
        ->assertSee('days left')
        ->assertSee('My leave requests')
        ->assertSee("Who's in today", escape: false)
        ->assertDontSee('Waiting for your decision');

    $this->actingAs($this->manager, 'employer');
    Livewire::test(Dashboard::class)
        ->assertSee('Management')
        ->assertSee('2 people report to you')
        ->assertSee('Waiting for your decision')
        ->assertSeeInOrder(['Management', 'My leave requests']);
});

it('lists upcoming holidays on the dashboard and links to the full leave history', function () {
    Holiday::create(['date' => '2027-02-01', 'name' => ['en' => 'Past Holiday']]);
    Holiday::create(['date' => '2027-03-02', 'name' => ['en' => 'James Ronald Webster Day']]);
    Holiday::create(['date' => '2028-12-25', 'name' => ['en' => 'Distant Holiday']]);
    Filament::setCurrentPanel(Filament::getPanel('employee'));
    $this->actingAs($this->employee, 'employer');

    Livewire::test(Dashboard::class)
        ->assertSee('Upcoming holidays')
        ->assertSee('James Ronald Webster Day')
        ->assertSee('tomorrow')
        ->assertDontSee('Past Holiday')
        ->assertDontSee('Distant Holiday')
        ->assertSee(LeaveHistory::getUrl());
});

it('shows an employee only their own full leave history', function () {
    $own = summaryLeave($this->employee, $this->annual, '2026-02-02', 2, LeaveRequestStatus::FinalApproved);
    $other = summaryLeave($this->colleague, $this->annual, '2026-02-02', 2, LeaveRequestStatus::FinalApproved);
    Filament::setCurrentPanel(Filament::getPanel('employee'));
    $this->actingAs($this->employee, 'employer');

    Livewire::test(LeaveHistory::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$other]);
});
