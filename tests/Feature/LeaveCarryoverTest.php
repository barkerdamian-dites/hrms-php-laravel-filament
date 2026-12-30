<?php

use App\Enums\LeaveAccrualStartRule;
use App\Enums\LeaveAccrualUnit;
use App\Enums\LeaveRequestStatus;
use App\Filament\Employee\Pages\Dashboard;
use App\Filament\Employee\Pages\SubmitLeaveRequest;
use App\Filament\Resources\LeaveBalanceResource\Pages\ListLeaveBalances;
use App\Filament\Resources\LeavePolicyResource\Pages\CreateLeavePolicy;
use App\Filament\Resources\LeavePolicyResource\Pages\EditLeavePolicy;
use App\Filament\Resources\LeavePolicyResource\Pages\ListLeavePolicies;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\LeaveLedgerEntry;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\LeaveBalanceCalculator;
use App\Settings\LeaveTrackingSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-06-14 10:00');
    app(LeaveTrackingSettings::class)->fill(['since' => '2026-06-15'])->save();

    $department = Department::factory()->create();
    $this->employee = Employer::create([
        'full_name' => ['en' => 'Cara Carryover'],
        'genre' => 'female',
        'email' => 'cara@example.com',
        'phone_number_1' => '+1 264 5551234',
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => $department->id,
        'ministry_id' => $department->ministry_id,
        'employment_status_id' => EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']])->id,
        'hire_date' => '2020-06-15',
        'probation_period_end_date' => '2020-09-15',
    ]);

    $this->annual = LeaveType::create(['name' => ['en' => 'Annual Leave'], 'default_unit' => 'DAY', 'is_paid' => true]);
    $this->sick = LeaveType::create(['name' => ['en' => 'Sick Leave'], 'default_unit' => 'DAY', 'is_paid' => true]);
    $policy = fn (LeaveType $type, array $details): LeavePolicy => LeavePolicy::create([
        'leave_type_id' => $type->id,
        'allow_hourly' => false,
        'allow_half_day' => true,
        'min_request_unit_minutes' => 240,
        'requires_approval' => true,
        'final_approver' => LeavePolicy::FINAL_UNIT_HEAD,
        'accrual_enabled' => true,
        'accrual_unit' => LeaveAccrualUnit::DayPerMonth,
        ...$details,
    ]);
    $this->annualPolicy = $policy($this->annual, [
        'accrual_rate' => 1.75, 'annual_cap' => 20, 'accrual_start_rule' => LeaveAccrualStartRule::HireDate,
        'carryover_enabled' => true, 'carryover_cap' => 7,
    ]);
    $policy($this->sick, ['accrual_rate' => 1, 'annual_cap' => 12, 'accrual_start_rule' => LeaveAccrualStartRule::AfterProbation]);
});

function takeLeave(Employer $employee, LeaveType $type, string $date, float $days): void
{
    LeaveRequest::create([
        'employer_id' => $employee->id,
        'ministry_id' => $employee->ministry_id,
        'leave_type_id' => $type->id,
        'day_part' => 'FULL_DAY',
        'start_at' => $date,
        'end_at' => $date,
        'duration_minutes' => $days * 480,
        'duration_days' => $days,
        'status' => LeaveRequestStatus::Submitted->value,
    ])->forceFill(['status' => LeaveRequestStatus::FinalApproved->value])->saveQuietly();
}

/** @return array{available: float, carried: float} */
function carryoverOf(Employer $employee, LeaveType $type): array
{
    $balance = app(LeaveBalanceCalculator::class)->getBalance($employee->fresh(), $type->id);

    return ['available' => $balance['minutes'] / 480, 'carried' => $balance['carried'] / 480];
}

it('carries unused days into the new leave year on its first day, up to the limit', function () {
    expect(carryoverOf($this->employee, $this->annual))->toBe(['available' => 19.25, 'carried' => 0]);

    $this->travelTo('2027-06-15 00:00');
    expect(carryoverOf($this->employee, $this->annual))->toBe(['available' => 7, 'carried' => 7]);

    $this->travelTo('2027-07-15');
    expect(carryoverOf($this->employee, $this->annual))->toBe(['available' => 8.75, 'carried' => 7]);

    $this->annualPolicy->update(['carryover_cap' => null]);
    expect(carryoverOf($this->employee, $this->annual)['carried'])->toBe(20);
});

it('carries only what was left after leave taken and adjustments, and never a shortfall', function () {
    takeLeave($this->employee, $this->annual, '2027-02-01', 15);
    LeaveLedgerEntry::create([
        'employer_id' => $this->employee->id,
        'ministry_id' => $this->employee->ministry_id,
        'leave_type_id' => $this->annual->id,
        'entry_type' => 'ADJUSTMENT',
        'amount_minutes' => -2 * 480,
        'occurred_on' => '2027-03-01',
    ]);
    $this->travelTo('2027-06-15');
    expect(carryoverOf($this->employee, $this->annual))->toBe(['available' => 3, 'carried' => 3]);

    takeLeave($this->employee, $this->annual, '2027-04-01', 10);
    expect(carryoverOf($this->employee, $this->annual))->toBe(['available' => 0, 'carried' => 0]);
});

it('counts days carried into one year when working out the next', function () {
    takeLeave($this->employee, $this->annual, '2027-08-02', 23);
    $this->travelTo('2028-06-15');

    // 7 carried + 20 earned - 23 taken
    expect(carryoverOf($this->employee, $this->annual)['carried'])->toBe(4);
});

it('drops carried days left over after the expiry date, but not those already used', function () {
    $this->annualPolicy->update(['carryover_expiry_date' => '08-31']);
    takeLeave($this->employee, $this->annual, '2027-07-01', 2);

    $this->travelTo('2027-08-31');
    expect(carryoverOf($this->employee, $this->annual))->toBe(['available' => 7 + 3.5 - 2, 'carried' => 7]);

    $this->travelTo('2027-09-01');
    expect(carryoverOf($this->employee, $this->annual))->toBe(['available' => 3.5, 'carried' => 2]);
});

it('carries nothing when the policy says so, from before leave was recorded, or for new employees', function () {
    $this->travelTo('2027-06-15');
    $this->annualPolicy->update(['carryover_enabled' => false]);
    expect(carryoverOf($this->employee, $this->annual)['carried'])->toBe(0);

    $this->annualPolicy->update(['carryover_enabled' => true]);
    app(LeaveTrackingSettings::class)->fill(['since' => '2027-06-15'])->save();
    app()->forgetScopedInstances();
    expect(carryoverOf($this->employee, $this->annual)['carried'])->toBe(0);

    app(LeaveTrackingSettings::class)->fill(['since' => '2026-06-15'])->save();
    $this->employee->update(['hire_date' => '2027-06-15']);
    expect(carryoverOf($this->employee, $this->annual)['carried'])->toBe(0);
});

it('does not count months before the employee was hired in a fixed leave year', function () {
    $this->annualPolicy->update(['accrual_start_rule' => LeaveAccrualStartRule::FixedDate, 'accrual_start_month_day' => '01-01']);
    $this->employee->update(['hire_date' => '2026-11-01']);
    $this->travelTo('2027-01-01');

    expect(carryoverOf($this->employee, $this->annual))->toBe(['available' => 3.5, 'carried' => 3.5]);
});

it('renews sick leave every year without carrying it over', function () {
    takeLeave($this->employee, $this->sick, '2027-01-11', 12);
    expect(carryoverOf($this->employee, $this->sick)['available'])->toBe(-4);

    $this->travelTo('2027-09-14');
    expect(carryoverOf($this->employee, $this->sick)['available'])->toBe(-1);

    $this->travelTo('2027-09-15');
    expect(carryoverOf($this->employee, $this->sick))->toBe(['available' => 0, 'carried' => 0]);

    $this->travelTo('2028-08-15');
    expect(carryoverOf($this->employee, $this->sick))->toBe(['available' => 11, 'carried' => 0]);
});

it('gives no sick leave before probation ends', function () {
    $this->employee->update(['hire_date' => '2027-05-01', 'probation_period_end_date' => '2027-08-01']);

    expect(carryoverOf($this->employee, $this->sick)['available'])->toBe(0);
});

it('shows carried days to HR and the employee', function () {
    $this->travelTo('2027-07-15 10:00');
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);
    Livewire::test(ListLeaveBalances::class)
        ->assertTableColumnStateSet('carried', '7 days', $this->employee)
        ->assertTableColumnStateSet('minutes', '8.8 days', $this->employee);

    Filament::setCurrentPanel(Filament::getPanel('employee'));
    $this->actingAs($this->employee, 'employer');
    Livewire::test(Dashboard::class)->assertSee('7 carried over');
    Livewire::test(SubmitLeaveRequest::class)
        ->fillForm(['leave_type_id' => $this->annual->id])
        ->assertSee('(includes 7 carried over)');
});

it('lets HR choose between all sick leave upfront and a part each month', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);
    $policy = LeavePolicy::firstWhere('leave_type_id', $this->sick->id);

    Livewire::test(EditLeavePolicy::class, ['record' => $policy->id])
        ->assertSee(['All at once, at the start of each year', 'A part each month', 'Days each month'])
        ->fillForm(['accrual_unit' => LeaveAccrualUnit::DayPerYear->value])
        ->assertSchemaStateSet(['accrual_rate' => 12])
        ->assertSee('Days each year')
        ->call('save')
        ->assertHasNoFormErrors();

    $this->travelTo('2027-09-15');
    expect(carryoverOf($this->employee, $this->sick)['available'])->toBe(12);
    Livewire::test(ListLeavePolicies::class)
        ->assertTableColumnStateSet('accrual_unit', '12 days at the start of each year', $policy)
        ->assertTableColumnStateSet('accrual_unit', '1.75 days each month', $this->annualPolicy);

    Livewire::test(EditLeavePolicy::class, ['record' => $policy->id])
        ->fillForm(['accrual_unit' => LeaveAccrualUnit::DayPerMonth->value])
        ->assertSchemaStateSet(['accrual_rate' => 1])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(carryoverOf($this->employee, $this->sick)['available'])->toBe(0);
});

it('counts in hours for leave types that are taken in hours', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);
    $hourly = LeaveType::create(['name' => ['en' => 'Hourly Permission'], 'default_unit' => 'HOUR', 'is_paid' => true]);

    Livewire::test(CreateLeavePolicy::class)
        ->fillForm(['leave_type_id' => $hourly->id])
        ->fillForm(['accrual_enabled' => true, 'accrual_unit' => LeaveAccrualUnit::HourPerYear->value])
        ->assertSee('Hours each year')
        ->fillForm(['accrual_rate' => 48, 'accrual_start_rule' => LeaveAccrualStartRule::AfterProbation->value])
        ->fillForm(['leave_type_id' => LeaveType::create(['name' => ['en' => 'Study Leave'], 'default_unit' => 'DAY', 'is_paid' => true])->id])
        ->assertSchemaStateSet(['accrual_unit' => LeaveAccrualUnit::DayPerYear->value])
        ->assertSee('Days each year');
});
