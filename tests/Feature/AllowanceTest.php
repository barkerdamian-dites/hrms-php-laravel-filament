<?php

use App\Enums\EmploymentActionType;
use App\Enums\SalaryCalculationType;
use App\Filament\Pages\Reports\PayrollRegisterReport;
use App\Filament\Pages\Reports\SocialSecurityReport;
use App\Filament\Resources\AllowanceResource\Pages\ManageAllowances;
use App\Filament\Resources\EmployerResource\Pages\CreateEmployer;
use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\EmployerResource\Pages\ViewEmployer;
use App\Filament\Resources\PositionResource\Pages\CreatePosition;
use App\Filament\Resources\PositionResource\Pages\EditPosition;
use App\Models\Activity;
use App\Models\Allowance;
use App\Models\ApprovalWorkflow;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Services\AllowanceService;
use App\Services\EmploymentActionService;
use App\Services\SalaryScaleService;
use App\Settings\AllowanceSettings;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);

    $this->service = app(AllowanceService::class);
    $this->template = SalaryStructure::create(['name' => 'Standard', 'default_currency_code' => 'XCD', 'is_active' => true]);
    EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->department = Department::factory()->create();

    $this->housing = Allowance::factory()->percentage(10)->create(['name' => ['en' => 'Housing Allowance']]);
    $this->phone = Allowance::factory()->create(['name' => ['en' => 'Phone Allowance'], 'value' => 50]);
    $this->uniform = Allowance::factory()->create(['name' => ['en' => 'Uniform Allowance'], 'value' => 75]);

    $this->officer = Position::create(['name' => ['en' => 'Officer']]);
    $this->director = Position::create(['name' => ['en' => 'Director']]);
    $this->service->set($this->officer, $this->housing, SalaryCalculationType::Percentage, 10);
    $this->service->set($this->officer, $this->phone, SalaryCalculationType::Fixed, 50);

    $this->employee = allowanceStaff('Olive Officer', $this->officer, 2000);
});

function allowanceStaff(string $name, ?Position $position, ?float $salary, ?SalaryStructure $template = null): Employer
{
    $employee = Employer::create([
        'full_name' => ['en' => $name],
        'genre' => 'female',
        'email' => str($name)->slug().'@example.com',
        'phone_number_1' => '+1264'.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => test()->department->id,
        'ministry_id' => test()->department->ministry_id,
        'position_id' => $position?->id,
        'employment_status_id' => EmploymentStatus::where('code', 'active')->value('id'),
        'hire_date' => '2024-01-01',
    ]);

    if ($salary) {
        $employee->compensations()->create([
            'salary_structure_id' => ($template ?? test()->template)->id,
            'currency_code' => 'XCD',
            'basic_salary' => $salary,
            'effective_from' => '2026-01-01',
        ]);
    }

    return $employee;
}

/** @return array<string, array{0: string, 1: ?float}> Source and monthly amount by allowance name. */
function allowancesOf(Employer $employee): array
{
    $employee = $employee->fresh();

    return app(AllowanceService::class)->forEmployee($employee, (float) $employee->currentCompensation()?->basic_salary)
        ->mapWithKeys(fn (array $line): array => [$line['allowance']->getTranslation('name', 'en') => [$line['source'], $line['amount']]])
        ->all();
}

function allowanceCard(string $action, ?Allowance $allowance = null, array $arguments = []): TestAction
{
    return TestAction::make($action)
        ->arguments($allowance ? ['allowance' => $allowance->id, ...$arguments] : [])
        ->schemaComponent('allowances.allowanceCards', schema: 'form');
}

it('gives an employee their position\'s percentage and fixed allowances', function () {
    expect(allowancesOf($this->employee))->toBe([
        'Housing Allowance' => ['position', 200.0],
        'Phone Allowance' => ['position', 50.0],
    ]);
});

it('follows the position when its allowances change', function () {
    Livewire::test(EditPosition::class, ['record' => $this->officer->id])
        ->assertSee('Housing Allowance')
        ->callAction(allowanceCard('editAllowance', $this->housing), ['calculation_type' => 'fixed', 'value' => 300])
        ->assertHasNoFormErrors()
        ->callAction(allowanceCard('removeAllowance', $this->phone))
        ->callAction(allowanceCard('addAllowance'), ['allowance_id' => $this->uniform->id, 'calculation_type' => 'fixed', 'value' => 80])
        ->assertHasNoFormErrors();

    expect(allowancesOf($this->employee))->toBe([
        'Housing Allowance' => ['position', 300.0],
        'Uniform Allowance' => ['position', 80.0],
    ]);
});

it('changes, adds, turns off and restores allowances for one employee only', function () {
    $colleague = allowanceStaff('Cora Colleague', $this->officer, 2000);

    Livewire::test(EditEmployer::class, ['record' => $this->employee->id])
        ->assertSee('Housing Allowance')
        ->callAction(allowanceCard('editAllowance', $this->housing), ['calculation_type' => 'percentage', 'value' => 12.5])
        ->assertHasNoFormErrors()
        ->callAction(allowanceCard('turnOffAllowance', $this->phone))
        ->callAction(allowanceCard('addAllowance'), ['allowance_id' => $this->uniform->id, 'calculation_type' => 'fixed', 'value' => 75])
        ->assertHasNoFormErrors()
        ->assertSee(['Changed for employee', 'Turned off', 'Employee only']);

    expect(allowancesOf($this->employee))->toBe([
        'Housing Allowance' => ['changed', 250.0],
        'Phone Allowance' => ['off', null],
        'Uniform Allowance' => ['personal', 75.0],
    ])->and(allowancesOf($colleague))->toBe([
        'Housing Allowance' => ['position', 200.0],
        'Phone Allowance' => ['position', 50.0],
    ]);

    Livewire::test(EditEmployer::class, ['record' => $this->employee->id])
        ->callAction(allowanceCard('resetAllowance', $this->housing))
        ->callAction(allowanceCard('resetAllowance', $this->phone, ['off' => true]))
        ->callAction(allowanceCard('removeAllowance', $this->uniform));

    expect($this->employee->allowances()->count())->toBe(0)
        ->and(allowancesOf($this->employee))->toBe(allowancesOf($colleague));
});

it('keeps following the position when the amount entered is the position\'s own', function () {
    $this->service->set($this->employee, $this->housing, SalaryCalculationType::Percentage, 15);
    $this->service->set($this->employee, $this->housing, SalaryCalculationType::Percentage, 10);

    expect($this->employee->allowances()->count())->toBe(0);
});

it('refuses percentages over 100 and empty amounts', function (mixed $value) {
    Livewire::test(EditEmployer::class, ['record' => $this->employee->id])
        ->callAction(allowanceCard('editAllowance', $this->housing), ['calculation_type' => 'percentage', 'value' => $value])
        ->assertHasFormErrors(['value']);
})->with([101, 0, null]);

it('only offers allowances the employee does not have', function () {
    Livewire::test(EditEmployer::class, ['record' => $this->employee->id])
        ->callAction(allowanceCard('addAllowance'), ['allowance_id' => $this->housing->id, 'calculation_type' => 'fixed', 'value' => 5])
        ->assertHasFormErrors(['allowance_id']);
});

it('shows allowances without edit buttons on the view page, and on the create page once a position is chosen', function () {
    Livewire::test(ViewEmployer::class, ['record' => $this->employee->id])
        ->assertSee(['Housing Allowance', 'XCD 2,250.00'])
        ->assertActionHidden(allowanceCard('editAllowance', $this->housing));

    Livewire::test(CreateEmployer::class)
        ->assertSee('Choose a position to see its allowances.')
        ->fillForm(['position_id' => $this->officer->id])
        ->assertSee('Housing Allowance');

    Livewire::test(CreatePosition::class)->assertSee('Save the position first');
});

it('works for an employee without a salary or a position', function () {
    $starter = allowanceStaff('Sid Starter', null, null);
    $this->service->set($starter, $this->housing, SalaryCalculationType::Percentage, 10);

    Livewire::test(EditEmployer::class, ['record' => $starter->id])->assertSee('No salary is set yet');

    expect($this->service->forEmployee($starter->fresh())->first()['amount'])->toBeNull();
});

it('includes basic salary and allowances in the payroll register', function () {
    $this->template->items()->create(['name' => ['en' => 'Loan'], 'type' => 'deduction', 'calculation_type' => 'fixed', 'value' => 100]);
    $this->template->items()->create(['name' => ['en' => 'Bonus'], 'type' => 'earning', 'calculation_type' => 'fixed', 'value' => 30]);

    Livewire::test(PayrollRegisterReport::class)
        ->assertTableColumnStateSet('allowances', 250.0, $this->employee)
        ->assertTableColumnStateSet('total_earnings', 30.0, $this->employee)
        ->assertTableColumnStateSet('net_pay', 2180.0, $this->employee);
});

it('manages the list of allowances, and keeps ones in use', function () {
    Livewire::test(ManageAllowances::class)
        ->callAction('create', ['name' => ['en' => 'Travel Allowance'], 'icon' => 'travel', 'calculation_type' => 'percentage', 'value' => 5])
        ->assertHasNoFormErrors()
        ->assertActionDisabled(TestAction::make(DeleteAction::class)->table($this->housing))
        ->assertActionEnabled(TestAction::make(DeleteAction::class)->table($this->uniform));

    expect(Allowance::where('name->en', 'Travel Allowance')->sole()->value)->toBe(5.0);
});

it('moves allowances out of pay templates without changing anyone\'s pay', function () {
    $this->employee->delete();
    $this->officer->allowances()->delete();
    Allowance::query()->delete();

    $management = SalaryStructure::create(['name' => 'Management', 'default_currency_code' => 'XCD', 'is_active' => true]);
    $this->template->items()->createMany([
        ['name' => ['en' => 'Housing'], 'type' => 'earning', 'calculation_type' => 'percentage', 'value' => 15],
        ['name' => ['en' => 'Phone'], 'type' => 'earning', 'calculation_type' => 'fixed', 'value' => 25],
        ['name' => ['en' => 'Loan'], 'type' => 'deduction', 'calculation_type' => 'fixed', 'value' => 10],
    ]);
    $management->items()->createMany([
        ['name' => ['en' => 'Housing'], 'type' => 'earning', 'calculation_type' => 'percentage', 'value' => 25],
        ['name' => ['en' => 'Car'], 'type' => 'earning', 'calculation_type' => 'fixed', 'value' => 400],
    ]);

    $this->director->update(['salary_structure_id' => $this->template->id]);
    $standardDirector = allowanceStaff('Stan Standard', $this->director, 1000);
    $managementDirector = allowanceStaff('Mia Management', $this->director, 1000, $management);
    $onlyOfficer = allowanceStaff('Ola Only', $this->officer, 1000, $management);
    $unplaced = allowanceStaff('Uma Unplaced', null, 1000);

    (require database_path('migrations/2026_12_29_175151_move_pay_template_earnings_to_allowances.php'))->up();

    expect(allowancesOf($standardDirector))->toBe(['Housing' => ['position', 150.0], 'Phone' => ['position', 25.0]])
        ->and(allowancesOf($managementDirector))->toBe(['Housing' => ['changed', 250.0], 'Phone' => ['off', null], 'Car' => ['personal', 400.0]])
        ->and(allowancesOf($onlyOfficer))->toBe(['Housing' => ['position', 250.0], 'Car' => ['position', 400.0]])
        ->and(allowancesOf($unplaced))->toBe(['Housing' => ['personal', 150.0], 'Phone' => ['personal', 25.0]])
        ->and($this->template->items()->pluck('type')->map->value->all())->toBe(['deduction'])
        ->and($management->items()->count())->toBe(0);
});

/** The officer acts as Director for March 2027, on an acting salary of 4,000 unless told otherwise. */
function actAsDirector(array $pay = ['basic_salary' => 4000, 'currency_code' => 'XCD']): void
{
    $test = test();
    $test->service->set($test->director, $test->housing, SalaryCalculationType::Percentage, 25);
    $test->service->set($test->director, $test->uniform, SalaryCalculationType::Fixed, 400);

    ApprovalWorkflow::factory()->forType(EmploymentActionType::Acting)->create()
        ->steps()->create(['step' => 1, 'name' => 'HR', 'approver_type' => 'user', 'user_id' => auth()->id()]);

    $test->travelTo('2027-03-01');
    $actions = app(EmploymentActionService::class);
    $acting = $actions->submit($test->employee, EmploymentActionType::Acting, [
        'effective_from' => '2027-03-01',
        'effective_to' => '2027-03-31',
        'to_position_id' => $test->director->id,
        'salary_structure_id' => $test->template->id,
        ...$pay,
    ]);
    $actions->approve($acting->approvals[0], auth()->user());
}

function setActingRule(string $rule): void
{
    Livewire::test(ManageAllowances::class)
        ->callAction('actingPolicy', ['acting_rule' => $rule])
        ->assertHasNoFormErrors();
}

it('leaves allowances unchanged while acting by default, on the normal salary', function () {
    $this->service->set($this->employee, $this->phone, SalaryCalculationType::Fixed, 60);
    $before = allowancesOf($this->employee);

    actAsDirector();

    expect($this->employee->fresh()->currentCompensation()->basic_salary)->toEqual(4000)
        ->and(allowancesOf($this->employee))->toBe($before);

    Livewire::test(EditEmployer::class, ['record' => $this->employee->id])
        ->assertSee(['Acting as Director until Mar 31, 2027', 'normal salary of XCD 2,000.00'])
        ->callAction(allowanceCard('editAllowance', $this->phone), ['calculation_type' => 'fixed', 'value' => 50]);

    expect($this->employee->allowances()->count())->toBe(0);
});

it('uses the current scale amount of the employee\'s own grade as the normal salary', function () {
    app(SalaryScaleService::class)->createScale(
        ['name' => 'Scale', 'effective_from' => '2026-01-01', 'currency_code' => 'XCD', 'amount_period' => 'monthly', 'max_step' => 2],
        [['grade' => '5', 'step' => 1, 'amount' => 2000], ['grade' => '5', 'step' => 2, 'amount' => 2200]],
    );
    $this->employee->update(['pay_basis' => 'scale', 'salary_grade' => '5', 'salary_step' => 1]);
    actAsDirector();
    $this->employee->fresh()->update(['salary_step' => 2]);

    expect(allowancesOf($this->employee)['Housing Allowance'])->toBe(['position', 220.0]);
});

it('replaces all of the employee\'s allowances while acting when the policy is to inherit, then gives them back', function () {
    $this->service->set($this->employee, $this->housing, SalaryCalculationType::Percentage, 12);
    $this->service->turnOff($this->employee, $this->phone);
    $before = allowancesOf($this->employee);

    setActingRule('inherit');
    actAsDirector();

    expect(allowancesOf($this->employee))->toBe([
        'Housing Allowance' => ['acting', 1000.0],
        'Uniform Allowance' => ['acting', 400.0],
    ]);

    Livewire::test(EditEmployer::class, ['record' => $this->employee->id])
        ->assertSee(['These allowances replace their own for now', 'From acting position'])
        ->assertActionHidden(allowanceCard('editAllowance', $this->housing))
        ->assertActionHidden(allowanceCard('addAllowance'));

    $this->travelTo('2027-04-01');
    app(EmploymentActionService::class)->processDue();

    expect(allowancesOf($this->employee))->toBe($before);
});

it('applies a change of policy to people already acting', function () {
    actAsDirector(pay: []);
    expect(allowancesOf($this->employee)['Housing Allowance'])->toBe(['position', 200.0]);

    setActingRule('inherit');
    app()->forgetInstance(AllowanceSettings::class);
    expect(allowancesOf($this->employee)['Housing Allowance'])->toBe(['acting', 500.0])
        ->and(Activity::where('description', 'Acting allowance policy was updated')->exists())->toBeTrue();

    setActingRule('unchanged');
    app()->forgetInstance(AllowanceSettings::class);
    expect(allowancesOf($this->employee)['Housing Allowance'])->toBe(['position', 200.0]);
});

it('only lets people who manage allowances change the acting policy', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::firstOrCreate(['name' => 'ViewAny:Allowance', 'guard_name' => 'web']));
    $this->actingAs($viewer);

    Livewire::test(ManageAllowances::class)->assertActionHidden('actingPolicy');
});

it('keeps people on temporary acting pay in the payroll and social security reports', function (string $rule, float $allowances) {
    $colleague = allowanceStaff('Cora Colleague', $this->officer, 3000);
    setActingRule($rule);
    actAsDirector();

    Livewire::test(PayrollRegisterReport::class)
        ->assertCanSeeTableRecords([$this->employee, $colleague])
        ->assertTableColumnStateSet('basic_salary', 4000, $this->employee)
        ->assertTableColumnStateSet('allowances', $allowances, $this->employee)
        ->assertTableColumnStateSet('net_pay', 4000 + $allowances, $this->employee)
        ->sortTable('basic_salary')
        ->assertCanSeeTableRecords([$colleague, $this->employee], inOrder: true);

    Livewire::test(SocialSecurityReport::class)
        ->assertCanSeeTableRecords([$this->employee])
        ->assertTableColumnStateSet('ss_base', 4000.0, $this->employee);

    $this->travelTo('2027-04-01');
    app(EmploymentActionService::class)->processDue();

    Livewire::test(PayrollRegisterReport::class)
        ->assertTableColumnStateSet('basic_salary', 2000, $this->employee)
        ->assertTableColumnStateSet('allowances', 250.0, $this->employee);
})->with([['unchanged', 250.0], ['inherit', 1400.0]]);
