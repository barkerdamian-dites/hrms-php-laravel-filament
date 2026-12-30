<?php

use App\Filament\Pages\OrganizationChart;
use App\Filament\Pages\Reports\EmployeeReport;
use App\Filament\Pages\Reports\PayrollRegisterReport;
use App\Filament\Resources\DepartmentResource\Pages\CreateDepartment;
use App\Filament\Resources\DepartmentResource\Pages\EditDepartment;
use App\Filament\Resources\DepartmentResource\Pages\ListDepartments;
use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\EmployerResource\Pages\ListEmployers;
use App\Filament\Resources\MinistryResource\Pages\EditMinistry;
use App\Filament\Resources\MinistryResource\Pages\ListMinistries;
use App\Filament\Resources\UnitResource\Pages\EditUnit;
use App\Filament\Resources\UnitResource\Pages\ListUnits;
use App\Models\Department;
use App\Models\Employer;
use App\Models\Ministry;
use App\Models\SalaryStructure;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);

    $this->health = Ministry::factory()->create(['name' => ['en' => 'Ministry of Health'], 'head_of_estimates' => '35']);
    $this->clinics = Department::factory()->for($this->health)->create(['name' => ['en' => 'Clinics']]);
    $this->nursing = Unit::factory()->for($this->clinics)->create(['name' => ['en' => 'Nursing']]);
});

function paidStaff(array $place): Employer
{
    $employee = Employer::create([
        'full_name' => ['en' => fake()->name()],
        'genre' => 'female',
        'email' => fake()->unique()->safeEmail(),
        'phone_number_1' => '+1264'.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'hire_date' => '2024-01-01',
        ...$place,
    ]);
    $employee->compensations()->create(['salary_structure_id' => SalaryStructure::firstOrCreate(['name' => 'Standard'])->id, 'currency_code' => 'XCD', 'basic_salary' => 3000, 'effective_from' => '2024-01-01']);

    return $employee;
}

it('uses the nearest number: the unit\'s, then the department\'s, then the ministry\'s', function () {
    $employee = paidStaff(['unit_id' => $this->nursing->id]);
    expect($employee->fresh()->effectiveHeadOfEstimates())->toBe('35')
        ->and($this->nursing->fresh()->headOfEstimatesSource()->is($this->health))->toBeTrue();

    $this->clinics->update(['head_of_estimates' => '036']);
    expect($employee->fresh()->effectiveHeadOfEstimates())->toBe('036');

    $this->nursing->update(['head_of_estimates' => '37']);
    expect($employee->fresh()->effectiveHeadOfEstimates())->toBe('37')
        ->and(paidStaff(['ministry_id' => $this->health->id])->effectiveHeadOfEstimates())->toBe('35')
        ->and(paidStaff(['ministry_id' => Ministry::governorOffice()->id])->effectiveHeadOfEstimates())->toBeNull();
});

it('is saved from the ministry, department and unit forms, numbers only', function (string $page, string $record) {
    $place = $this->{$record};

    Livewire::test($page, ['record' => $place->id])
        ->fillForm(['head_of_estimates' => '4A'])->call('save')->assertHasFormErrors(['head_of_estimates'])
        ->fillForm(['head_of_estimates' => '042'])->call('save')->assertHasNoFormErrors();
    expect($place->fresh()->head_of_estimates)->toBe('042');

    Livewire::test($page, ['record' => $place->id])
        ->fillForm(['head_of_estimates' => ''])->call('save')->assertHasNoFormErrors();
    expect(filled($place->fresh()->head_of_estimates))->toBeFalse();
})->with([
    'ministry' => [EditMinistry::class, 'health'],
    'department' => [EditDepartment::class, 'clinics'],
    'unit' => [EditUnit::class, 'nursing'],
]);

it('shows which number applies when the field is left empty', function () {
    Livewire::test(CreateDepartment::class)
        ->assertDontSee('35 (from Ministry of Health)')
        ->fillForm(['ministry_id' => $this->health->id])
        ->assertSee('35 (from Ministry of Health)');
    Livewire::test(EditUnit::class, ['record' => $this->nursing->id])->assertSee('35 (from Ministry of Health)');
});

it('is saved from the organization chart', function () {
    $chart = fn (string $action, array $arguments, array $data) => Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make($action)->arguments($arguments), $data)->assertHasNoFormErrors();

    $chart('editMinistry', ['ministry' => $this->health->id], ['head_of_estimates' => '50']);
    $chart('editDepartment', ['department' => $this->clinics->id], ['head_of_estimates' => '51']);
    $chart('editUnit', ['unit' => $this->nursing->id], ['head_of_estimates' => '52']);
    $chart('createDepartment', ['ministry' => $this->health->id], ['name' => ['en' => 'Dental'], 'head_of_estimates' => '53']);
    $chart('createUnit', ['department' => $this->clinics->id], ['name' => ['en' => 'Pharmacy'], 'head_of_estimates' => '54']);

    expect($this->health->fresh()->head_of_estimates)->toBe('50')
        ->and($this->clinics->fresh()->head_of_estimates)->toBe('51')
        ->and($this->nursing->fresh()->head_of_estimates)->toBe('52')
        ->and(Department::where('head_of_estimates', '53')->count())->toBe(1)
        ->and(Unit::where('head_of_estimates', '54')->count())->toBe(1);

    // Opening and saving without touching it keeps it.
    $chart('editDepartment', ['department' => $this->clinics->id], []);
    $chart('editUnit', ['unit' => $this->nursing->id], []);
    expect($this->clinics->fresh()->head_of_estimates)->toBe('51')->and($this->nursing->fresh()->head_of_estimates)->toBe('52');
});

it('is listed for ministries, departments and units', function () {
    Livewire::test(ListMinistries::class)->assertTableColumnStateSet('head_of_estimates', '35', $this->health);
    Livewire::test(ListDepartments::class)->assertTableColumnStateSet('head_of_estimates', '35', $this->clinics)->assertSee('From Ministry of Health');
    Livewire::test(ListUnits::class)->assertTableColumnStateSet('head_of_estimates', '35', $this->nursing);
});

it('filters and sorts employees by the number they are paid from', function (string $page) {
    $this->nursing->update(['head_of_estimates' => '37']);
    $nurse = paidStaff(['unit_id' => $this->nursing->id]);
    $clerk = paidStaff(['department_id' => $this->clinics->id, 'ministry_id' => $this->health->id]);

    Livewire::test($page)
        ->assertTableColumnStateSet('head_of_estimates', '37', $nurse)
        ->sortTable('head_of_estimates', 'desc')->assertCanSeeTableRecords([$nurse, $clerk], inOrder: true)
        ->sortTable('head_of_estimates', 'asc')->assertCanSeeTableRecords([$clerk, $nurse], inOrder: true)
        ->filterTable('head_of_estimates', '35')->assertCanSeeTableRecords([$clerk])->assertCanNotSeeTableRecords([$nurse]);
})->with(['employees' => [ListEmployers::class], 'employee directory' => [EmployeeReport::class], 'payroll register' => [PayrollRegisterReport::class]]);

it('shows the number on the employee form', function () {
    Livewire::test(EditEmployer::class, ['record' => paidStaff(['unit_id' => $this->nursing->id])->id])
        ->assertSee('Head of estimates: 35, from Ministry of Health.');
});
