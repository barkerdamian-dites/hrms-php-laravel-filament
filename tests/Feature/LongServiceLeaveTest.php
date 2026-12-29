<?php

use App\Enums\LeaveAccrualStartRule;
use App\Enums\LeaveAccrualUnit;
use App\Enums\LeaveRequestStatus;
use App\Filament\Employee\Pages\Dashboard;
use App\Filament\Employee\Pages\SubmitLeaveRequest;
use App\Filament\Pages\Reports\LeaveBalanceReport;
use App\Filament\Resources\LeaveBalanceResource;
use App\Filament\Resources\LeaveBalanceResource\Pages\ListLeaveBalances;
use App\Filament\Resources\LeaveLedgerEntryResource\Pages\EditLeaveLedgerEntry;
use App\Filament\Resources\LeaveLedgerEntryResource\Pages\ListLeaveLedgerEntries;
use App\Filament\Resources\LeavePolicyResource\Pages\EditLeavePolicy;
use App\Filament\Resources\LeavePolicyResource\Pages\ListLeavePolicies;
use App\Filament\Resources\LeaveRequestResource\Pages\ViewLeaveRequest;
use App\Models\Activity;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\LeaveLedgerEntry;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\LeaveBalanceCalculator;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-03-01 10:00');

    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);

    $department = Department::factory()->create();
    $this->employee = Employer::create([
        'full_name' => ['en' => 'Lena Longserving'],
        'genre' => 'female',
        'email' => 'lena@example.com',
        'phone_number_1' => '+1 264 5551234',
        'date_of_birth' => '1980-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => $department->id,
        'ministry_id' => $department->ministry_id,
        'employment_status_id' => EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']])->id,
        'hire_date' => '2017-03-01',
    ]);

    $this->annual = LeaveType::create(['name' => ['en' => 'Annual Leave'], 'default_unit' => 'DAY', 'is_paid' => true]);
    $this->sick = LeaveType::create(['name' => ['en' => 'Sick Leave'], 'default_unit' => 'DAY', 'is_paid' => true]);
    [$this->annualPolicy, $this->sickPolicy] = collect([$this->annual, $this->sick])->map(fn (LeaveType $type): LeavePolicy => LeavePolicy::create([
        'leave_type_id' => $type->id,
        'allow_hourly' => false,
        'allow_half_day' => true,
        'min_request_unit_minutes' => 240,
        'requires_approval' => true,
        'final_approver' => LeavePolicy::FINAL_UNIT_HEAD,
        'accrual_enabled' => true,
        'accrual_rate' => 25,
        'accrual_unit' => LeaveAccrualUnit::DayPerYear,
        'accrual_start_rule' => LeaveAccrualStartRule::HireDate,
        'annual_cap' => 20,
    ]))->all();
});

function leaveDaysOf(Employer $employee, LeaveType $type): float
{
    return app(LeaveBalanceCalculator::class)->getBalance($employee->fresh(), $type->id)['days'];
}

it('adds 5 days to annual leave only, on top of the yearly cap, from the day 10 years are reached', function () {
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(25.0)
        ->and(leaveDaysOf($this->employee, $this->sick))->toBe(20.0);

    $this->employee->update(['hire_date' => '2017-03-02']);
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(20.0);

    $this->travel(1)->days();
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(25.0);
});

it('counts service from the current employment and gives the days once each leave year', function () {
    LeaveRequest::create([
        'employer_id' => $this->employee->id,
        'ministry_id' => $this->employee->ministry_id,
        'leave_type_id' => $this->annual->id,
        'day_part' => 'FULL_DAY',
        'start_at' => '2027-03-08 00:00',
        'end_at' => '2027-03-10 23:59',
        'duration_minutes' => 3 * 480,
        'duration_days' => 3,
        'status' => LeaveRequestStatus::Submitted->value,
    ])->forceFill(['status' => LeaveRequestStatus::FinalApproved->value])->saveQuietly();

    expect(leaveDaysOf($this->employee, $this->annual))->toBe(22.0);

    $this->travelTo('2028-03-01');
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(25.0);

    $this->employee->update(['hire_date' => '2026-01-01']);
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(20.0);
});

it('applies to a ministry with its own annual leave policy, and when leave builds up monthly', function () {
    $this->annualPolicy->replicate()->fill([
        'ministry_id' => $this->employee->ministry_id,
        'accrual_rate' => 2,
        'accrual_unit' => LeaveAccrualUnit::DayPerMonth,
        'accrual_start_rule' => LeaveAccrualStartRule::FixedDate,
        'accrual_start_month_day' => '01-01',
    ])->save();

    expect(leaveDaysOf($this->employee, $this->annual))->toBe(4.0 + 5.0);
});

it('starts a fixed-date leave year at midnight on its first day', function () {
    $this->annualPolicy->update(['accrual_start_rule' => LeaveAccrualStartRule::FixedDate, 'accrual_start_month_day' => '03-01', 'accrual_rate' => 1, 'accrual_unit' => LeaveAccrualUnit::DayPerMonth]);

    expect(leaveDaysOf($this->employee, $this->annual))->toBe(5.0);
});

it('lets HR change the rule for everyone, or turn it off', function () {
    Livewire::test(ListLeavePolicies::class)
        ->assertActionHasLabel('longServiceLeave', 'Long service: +5 days after 10 years')
        ->callAction('longServiceLeave', ['years' => 0, 'extra_days' => -1])
        ->assertHasFormErrors(['years', 'extra_days'])
        ->setActionData(['years' => 8, 'extra_days' => 7.5])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertActionHasLabel('longServiceLeave', 'Long service: +7.5 days after 8 years');

    $this->employee->update(['hire_date' => '2019-01-01']);
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(27.5)
        ->and(Activity::where('description', 'Long service leave rule was updated')->exists())->toBeTrue();

    Livewire::test(EditLeavePolicy::class, ['record' => $this->annualPolicy->id])
        ->callAction('longServiceLeave', ['years' => 8, 'extra_days' => 0])
        ->assertHasNoFormErrors()
        ->assertActionHasLabel('longServiceLeave', 'Long service: off');
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(20.0);

    Livewire::test(EditLeavePolicy::class, ['record' => $this->sickPolicy->id])->assertActionDoesNotExist('longServiceLeave');
});

it('only lets people who can edit leave policies change the rule', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::firstOrCreate(['name' => 'ViewAny:LeavePolicy', 'guard_name' => 'web']));
    $this->actingAs($viewer);

    Livewire::test(ListLeavePolicies::class)->assertActionHidden('longServiceLeave');
});

it('shows the extra days to the employee and their approver', function () {
    $request = LeaveRequest::create([
        'employer_id' => $this->employee->id,
        'ministry_id' => $this->employee->ministry_id,
        'leave_type_id' => $this->annual->id,
        'day_part' => 'FULL_DAY',
        'start_at' => '2027-04-05 00:00',
        'end_at' => '2027-04-06 23:59',
        'duration_minutes' => 960,
        'duration_days' => 2,
        'status' => LeaveRequestStatus::Submitted->value,
    ]);
    Livewire::test(ViewLeaveRequest::class, ['record' => $request->id])->assertSee('Earned this period 25 (includes 5 for long service)');

    Filament::setCurrentPanel(Filament::getPanel('employee'));
    $this->actingAs($this->employee, 'employer');
    Livewire::test(Dashboard::class)->assertSee('25 days earned, including 5 for long service');
    Livewire::test(SubmitLeaveRequest::class)
        ->fillForm(['leave_type_id' => $this->annual->id])
        ->assertSee('(includes 5 for long service)');
});

it('shows live balances on the leave balances page and report, for each leave type', function (string $page) {
    foreach ([['2027-03-08', 3, LeaveRequestStatus::FinalApproved], ['2027-04-05', 2, LeaveRequestStatus::Submitted]] as [$from, $days, $status]) {
        LeaveRequest::create([
            'employer_id' => $this->employee->id,
            'ministry_id' => $this->employee->ministry_id,
            'leave_type_id' => $this->annual->id,
            'day_part' => 'FULL_DAY',
            'start_at' => $from,
            'end_at' => $from,
            'duration_minutes' => $days * 480,
            'duration_days' => $days,
            'status' => LeaveRequestStatus::Submitted->value,
        ])->forceFill(['status' => $status->value])->saveQuietly();
    }

    Livewire::test($page)
        ->assertCanSeeTableRecords([$this->employee])
        ->assertTableColumnStateSet('accrued', '25 days', $this->employee)
        ->assertTableColumnStateSet('long_service', '5 days', $this->employee)
        ->assertTableColumnStateSet('used', '3 days', $this->employee)
        ->assertTableColumnStateSet('pending', '2 days', $this->employee)
        ->assertTableColumnStateSet('minutes', '22 days', $this->employee)
        ->filterTable('leave_type', $this->sick->id)
        ->assertTableColumnStateSet('minutes', '20 days', $this->employee)
        ->assertTableColumnHidden('long_service')
        ->searchTable('nobody')
        ->assertCanNotSeeTableRecords([$this->employee]);
})->with(['page' => [ListLeaveBalances::class], 'report' => [LeaveBalanceReport::class]]);

it('has no way to type in a leave balance', function () {
    expect(LeaveBalanceResource::hasPage('create'))->toBeFalse()
        ->and(LeaveBalanceResource::hasPage('edit'))->toBeFalse();
});

it('counts ledger adjustments and expiries of the current leave year, and nothing else from the ledger', function () {
    $entry = fn (string $type, int $days, string $date) => LeaveLedgerEntry::create([
        'employer_id' => $this->employee->id,
        'ministry_id' => $this->employee->ministry_id,
        'leave_type_id' => $this->annual->id,
        'entry_type' => $type,
        'amount_minutes' => $days * 480,
        'occurred_on' => $date,
    ]);

    $adjustment = $entry('ADJUSTMENT', -2, '2027-03-01');
    $entry('EXPIRY', 1, '2027-03-01');
    $entry('ACCRUAL', 50, '2027-03-01');
    $entry('DEDUCTION', -50, '2027-03-01');
    $entry('ADJUSTMENT', 50, '2027-02-28');
    $entry('ADJUSTMENT', 50, '2027-03-02');
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(22.0)
        ->and(leaveDaysOf($this->employee, $this->sick))->toBe(20.0);

    $adjustment->delete();
    expect(leaveDaysOf($this->employee, $this->annual))->toBe(24.0);
});

it('lets HR add or take away leave from the balances page and the ledger', function () {
    Livewire::test(ListLeaveBalances::class)
        ->callAction(TestAction::make('adjustBalance')->table($this->employee), ['direction' => 'take', 'amount' => 2, 'note' => 'Took leave before joining the system'])
        ->assertHasNoFormErrors()
        ->assertTableColumnStateSet('adjusted', '-2 days', $this->employee)
        ->assertTableColumnStateSet('minutes', '23 days', $this->employee);

    $unpaid = LeaveType::create(['name' => ['en' => 'Unpaid Leave'], 'default_unit' => 'DAY', 'is_paid' => false]);
    Livewire::test(ListLeaveLedgerEntries::class)
        ->callAction('adjustBalance', ['employer_id' => $this->employee->id, 'leave_type_id' => $unpaid->id, 'direction' => 'add', 'amount' => 1, 'note' => 'x'])
        ->assertHasFormErrors(['leave_type_id'])
        ->setActionData(['leave_type_id' => $this->annual->id, 'amount' => 0.5])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(leaveDaysOf($this->employee, $this->annual))->toBe(23.5);

    Filament::setCurrentPanel(Filament::getPanel('employee'));
    $this->actingAs($this->employee, 'employer');
    Livewire::test(Dashboard::class)->assertSee('adjusted by HR −1.5');
});

it('hides the adjust button from people who cannot add ledger entries', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::firstOrCreate(['name' => 'ViewAny:LeaveBalances', 'guard_name' => 'web']));
    $this->actingAs($viewer);

    Livewire::test(ListLeaveBalances::class)->assertActionHidden(TestAction::make('adjustBalance')->table($this->employee));
});

it('only lets HR edit and choose the ledger entries that change the balance', function () {
    [$accrual, $deduction, $reversal, $adjustment, $expiry] = collect(['ACCRUAL', 'DEDUCTION', 'REVERSAL', 'ADJUSTMENT', 'EXPIRY'])->map(fn (string $type): LeaveLedgerEntry => LeaveLedgerEntry::create([
        'employer_id' => $this->employee->id,
        'ministry_id' => $this->employee->ministry_id,
        'leave_type_id' => $this->annual->id,
        'entry_type' => $type,
        'amount_minutes' => 480,
        'occurred_on' => '2027-03-01',
    ]))->all();

    $list = Livewire::test(ListLeaveLedgerEntries::class)->assertCanSeeTableRecords([$accrual, $deduction, $reversal, $adjustment, $expiry]);

    foreach ([$accrual, $deduction, $reversal] as $history) {
        $list->assertActionHidden(TestAction::make('edit')->table($history))
            ->assertActionHidden(TestAction::make('delete')->table($history));
        Livewire::test(EditLeaveLedgerEntry::class, ['record' => $history->id])->assertForbidden();
    }

    foreach ([$adjustment, $expiry] as $change) {
        $list->assertActionVisible(TestAction::make('edit')->table($change))
            ->assertActionVisible(TestAction::make('delete')->table($change));
    }

    Livewire::test(EditLeaveLedgerEntry::class, ['record' => $adjustment->id])
        ->assertFormFieldExists('entry_type', fn (Select $field): bool => $field->getOptions() === ['ADJUSTMENT' => 'Adjustment', 'EXPIRY' => 'Expiry'])
        ->fillForm(['entry_type' => 'ACCRUAL'])
        ->call('save')
        ->assertHasFormErrors(['entry_type'])
        ->fillForm(['entry_type' => 'ADJUSTMENT', 'amount_minutes' => -480])
        ->call('save')
        ->assertHasNoFormErrors();
});
