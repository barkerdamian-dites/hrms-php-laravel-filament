<?php

use App\Enums\CareerStream;
use App\Filament\Pages\Reports\EmployeeReport;
use App\Filament\Resources\ApplicantResource\Pages\ListApplicants;
use App\Filament\Resources\EmployerResource;
use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\EmployerResource\Pages\ListEmployers;
use App\Models\Applicant;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->department = Department::factory()->create();
    $this->status = EmploymentStatus::firstOrCreate(['code' => 'active'], ['name' => ['en' => 'Active']]);
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);
});

function identifiedStaff(string $name, array $details = []): Employer
{
    return Employer::create([
        'full_name' => ['en' => $name],
        'genre' => 'female',
        'email' => fake()->unique()->safeEmail(),
        'phone_number_1' => '+1264'.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => test()->department->id,
        'ministry_id' => test()->department->ministry_id,
        'employment_status_id' => test()->status->id,
        'hire_date' => '2024-01-01',
        ...$details,
    ]);
}

it('saves the employee ID, file reference and career stream from the employee form', function () {
    $employee = identifiedStaff('Rose Webster');

    Livewire::test(EditEmployer::class, ['record' => $employee->id])
        ->fillForm(['employee_number' => ' 10452 ', 'file_reference' => 'CAB-3/117', 'career_stream' => 't2'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($employee->fresh())
        ->employee_number->toBe('10452')
        ->file_reference->toBe('CAB-3/117')
        ->career_stream->toBe('T2');

    // Saving again keeps their own ID, and all three can be cleared.
    Livewire::test(EditEmployer::class, ['record' => $employee->id])
        ->call('save')->assertHasNoFormErrors()
        ->fillForm(['employee_number' => '', 'file_reference' => '', 'career_stream' => ''])
        ->call('save')->assertHasNoFormErrors();
    expect($employee->fresh())->employee_number->toBeNull()->career_stream->toBeNull();
});

it('only accepts M, E, T or S followed by a number', function (string $code, bool $accepted) {
    $page = Livewire::test(EditEmployer::class, ['record' => identifiedStaff('Rose Webster')->id])
        ->fillForm(['career_stream' => $code])
        ->call('save');

    $accepted ? $page->assertHasNoFormErrors() : $page->assertHasFormErrors(['career_stream']);
})->with([['M1', true], ['E4', true], ['s3', true], ['T5', true], ['X1', false], ['T0', false], ['T', false], ['2T', false], ['T22', false]]);

it('does not let two employees share an employee ID, but several can have none', function () {
    identifiedStaff('Rose Webster', ['employee_number' => '10452']);
    identifiedStaff('Sam Hodge', ['employee_number' => '']);
    $third = identifiedStaff('Ann Gumbs', ['employee_number' => '']);

    Livewire::test(EditEmployer::class, ['record' => $third->id])
        ->fillForm(['employee_number' => '10452'])
        ->call('save')
        ->assertHasFormErrors(['employee_number' => 'unique']);
});

it('finds employees by ID or file reference and filters them by stream', function (string $page) {
    $rose = identifiedStaff('Rose Webster', ['employee_number' => '10452', 'file_reference' => 'CAB-3/117', 'career_stream' => 'T2']);
    $sam = identifiedStaff('Sam Hodge', ['employee_number' => '20999', 'file_reference' => 'CAB-9/001', 'career_stream' => 'M1']);
    $none = identifiedStaff('Ann Gumbs');

    foreach (['10452', 'CAB-3/117'] as $search) {
        Livewire::test($page)->searchTable($search)->assertCanSeeTableRecords([$rose])->assertCanNotSeeTableRecords([$sam, $none]);
    }

    Livewire::test($page)->filterTable('career_stream', 'T')->assertCanSeeTableRecords([$rose])->assertCanNotSeeTableRecords([$sam, $none]);
})->with(['employees' => [ListEmployers::class], 'employee directory' => [EmployeeReport::class]]);

it('finds employees by ID in the search at the top', function () {
    identifiedStaff('Rose Webster', ['employee_number' => '10452']);
    identifiedStaff('Sam Hodge', ['employee_number' => '20999']);

    expect(EmployerResource::getGlobalSearchResults('10452'))->toHaveCount(1);
});

it('asks for them when an applicant is hired', function () {
    // The same record number as the applicant, so the check must not mistake one for the other.
    $rose = identifiedStaff('Rose Webster', ['employee_number' => '10452']);
    $applicant = Applicant::factory()->hired()->create(['id' => $rose->id, 'phone' => '+12645551234']);
    $details = ['genre' => 'female', 'date_of_birth' => '1995-04-12', 'marital_status' => 'single', 'hire_date' => '2026-12-16', 'file_reference' => 'CAB-4/002', 'career_stream' => 's1'];
    $convert = TestAction::make('convertToEmployee')->table($applicant);

    Livewire::test(ListApplicants::class)
        ->callAction($convert, [...$details, 'employee_number' => '10452'])
        ->assertHasFormErrors(['employee_number' => 'unique']);
    Livewire::test(ListApplicants::class)
        ->callAction($convert, [...$details, 'employee_number' => '10453'])
        ->assertHasNoFormErrors();

    expect(Employer::firstWhere('employee_number', '10453'))->file_reference->toBe('CAB-4/002')->career_stream->toBe('S1');
});

it('describes a code in words', function () {
    expect(CareerStream::describe('T2'))->toBe('Technical, level 2')
        ->and(CareerStream::describe(null))->toBeNull();
});
