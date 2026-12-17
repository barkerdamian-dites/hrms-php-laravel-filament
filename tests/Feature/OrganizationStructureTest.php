<?php

use App\Filament\Pages\OrganizationChart;
use App\Models\Department;
use App\Models\Employer;
use App\Models\Ministry;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function actingAsSuperAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    test()->actingAs($admin);

    return $admin;
}

function makeEmployee(Department $department, string $email): Employer
{
    return Employer::create([
        'full_name' => ['en' => 'Test Employee'],
        'genre' => 'male',
        'email' => $email,
        'phone_number_1' => '+964 75'.fake()->unique()->numerify('########'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => $department->id,
        'ministry_id' => $department->ministry_id,
        'hire_date' => '2024-01-01',
    ]);
}

it('creates the Governor\'s Office as the root of the structure', function () {
    $governorOffice = Ministry::governorOffice();

    expect($governorOffice->getTranslation('name', 'en'))->toBe("Governor's Office")
        ->and($governorOffice->isDeletable())->toBeFalse()
        ->and(Ministry::where('is_governor_office', true)->count())->toBe(1);
});

it('renders the chart with ministries and their departments', function () {
    actingAsSuperAdmin();
    $ministry = Ministry::factory()->create(['name' => ['en' => 'Ministry of Health']]);
    Department::factory()->for($ministry)->create(['name' => ['en' => 'Public Hospitals']]);
    Department::factory()->for(Ministry::governorOffice())->create(['name' => ['en' => 'Protocol']]);

    $this->get(OrganizationChart::getUrl())
        ->assertOk()
        ->assertSee("Governor's Office")
        ->assertSee('Ministry of Health')
        ->assertSee('Public Hospitals')
        ->assertSee('Protocol');
});

it('forbids the chart to users without permission', function () {
    $this->actingAs(User::factory()->create());

    $this->get(OrganizationChart::getUrl())->assertForbidden();
});

it('adds a ministry from the chart', function () {
    actingAsSuperAdmin();

    Livewire::test(OrganizationChart::class)
        ->callAction('createMinistry', ['name' => ['en' => 'Ministry of Education'], 'address' => ['en' => 'Duhok']])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $ministry = Ministry::ministriesOnly()->sole();

    expect($ministry->getTranslation('name', 'en'))->toBe('Ministry of Education')
        ->and($ministry->is_governor_office)->toBeFalse();
});

it('adds a department under a ministry or the Governor\'s Office', function (bool $underGovernorOffice) {
    actingAsSuperAdmin();
    $unit = $underGovernorOffice ? Ministry::governorOffice() : Ministry::factory()->create();

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('createDepartment')->arguments(['ministry' => $unit->id]), ['name' => ['en' => 'Legal Affairs']])
        ->assertHasNoFormErrors();

    expect($unit->departments()->sole()->getTranslation('name', 'en'))->toBe('Legal Affairs');
})->with(['ministry' => false, 'governor office' => true]);

it('requires a department name', function () {
    actingAsSuperAdmin();

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('createDepartment')->arguments(['ministry' => Ministry::governorOffice()->id]), ['name' => ['en' => '']])
        ->assertHasFormErrors(['name.en' => 'required']);

    expect(Department::count())->toBe(0);
});

it('renames a ministry', function () {
    actingAsSuperAdmin();
    $ministry = Ministry::factory()->create(['name' => ['en' => 'Old Name']]);

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('editMinistry')->arguments(['ministry' => $ministry->id]), ['name' => ['en' => 'Ministry of Interior']])
        ->assertHasNoFormErrors();

    expect($ministry->refresh()->getTranslation('name', 'en'))->toBe('Ministry of Interior');
});

it('moves a department and its employees to another ministry by drag and drop', function () {
    actingAsSuperAdmin();
    $from = Ministry::factory()->create();
    $to = Ministry::factory()->create();
    $department = Department::factory()->for($from)->create();
    $employee = makeEmployee($department, 'a@example.com');

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('moveDepartment')->arguments(['department' => $department->id, 'ministry' => $to->id]))
        ->assertNotified();

    expect($department->refresh()->ministry_id)->toBe($to->id)
        ->and($employee->refresh()->ministry_id)->toBe($to->id);
});

it('moves a department to another ministry from its edit modal', function () {
    actingAsSuperAdmin();
    $to = Ministry::factory()->create();
    $department = Department::factory()->create();
    $employee = makeEmployee($department, 'b@example.com');

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('editDepartment')->arguments(['department' => $department->id]), [
            'ministry_id' => $to->id,
            'name' => ['en' => 'Renamed Department'],
        ])
        ->assertHasNoFormErrors();

    expect($department->refresh())
        ->ministry_id->toBe($to->id)
        ->getTranslation('name', 'en')->toBe('Renamed Department')
        ->and($employee->refresh()->ministry_id)->toBe($to->id);
});

it('deletes an empty ministry', function () {
    actingAsSuperAdmin();
    $ministry = Ministry::factory()->create();

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('deleteMinistry')->arguments(['ministry' => $ministry->id]));

    expect(Ministry::find($ministry->id))->toBeNull();
});

it('refuses to delete a ministry that still has departments', function () {
    actingAsSuperAdmin();
    $ministry = Ministry::factory()->create();
    Department::factory()->for($ministry)->create();

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('deleteMinistry')->arguments(['ministry' => $ministry->id]))
        ->assertNotified('This ministry cannot be deleted');

    expect(Ministry::find($ministry->id))->not->toBeNull();
});

it('never deletes the Governor\'s Office', function () {
    actingAsSuperAdmin();
    $governorOffice = Ministry::governorOffice();

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('deleteMinistry')->arguments(['ministry' => $governorOffice->id]))
        ->assertNotified('This ministry cannot be deleted');

    expect(Ministry::find($governorOffice->id))->not->toBeNull();
});

it('refuses to delete a department that still has employees', function () {
    actingAsSuperAdmin();
    $department = Department::factory()->create();
    makeEmployee($department, 'c@example.com');

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('deleteDepartment')->arguments(['department' => $department->id]))
        ->assertNotified('This department cannot be deleted');

    expect(Department::find($department->id))->not->toBeNull();
});

it('deletes an empty department', function () {
    actingAsSuperAdmin();
    $department = Department::factory()->create();

    Livewire::test(OrganizationChart::class)
        ->callAction(TestAction::make('deleteDepartment')->arguments(['department' => $department->id]));

    expect(Department::find($department->id))->toBeNull();
});
