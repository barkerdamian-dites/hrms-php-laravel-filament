<?php

use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\EmployerResource\Pages\ListEmployers;
use App\Filament\Resources\PositionResource\Pages\EditPosition;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\Ministry;
use App\Models\Position;
use App\Models\User;
use App\Services\LeaveApprovalChain;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->active = EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $this->terminated = EmploymentStatus::create(['code' => 'terminated', 'name' => ['en' => 'Terminated']]);

    $this->ministry = Ministry::factory()->create();
    $this->works = Department::factory()->create(['ministry_id' => $this->ministry->id]);
    $this->roads = Department::factory()->create(['ministry_id' => $this->ministry->id]);

    $this->secretary = Position::create(['name' => ['en' => 'Permanent Secretary']]);
    $this->director = Position::create(['name' => ['en' => 'Director'], 'reports_to_position_id' => $this->secretary->id]);
    $this->deputy = Position::create(['name' => ['en' => 'Deputy Director'], 'reports_to_position_id' => $this->director->id]);
});

function staffMember(string $name, Position $position, ?Department $department, ?Ministry $ministry = null): Employer
{
    return Employer::create([
        'full_name' => ['en' => $name],
        'genre' => 'female',
        'email' => str($name)->slug().'@example.com',
        'phone_number_1' => '+1 264 '.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => $department?->id,
        'ministry_id' => ($ministry ?? test()->ministry)->id,
        'position_id' => $position->id,
        'employment_status_id' => test()->active->id,
        'hire_date' => '2024-01-01',
    ]);
}

it('reports a Deputy Director to the Director of the same department, and a Director to the Permanent Secretary', function () {
    $ps = staffMember('Pat Secretary', $this->secretary, null);
    $worksDirector = staffMember('Wendy Works', $this->director, $this->works);
    staffMember('Rob Roads', $this->director, $this->roads);
    $deputy = staffMember('Dee Deputy', $this->deputy, $this->works);

    expect($deputy->fresh()->manager_id)->toBe($worksDirector->id)
        ->and($worksDirector->fresh()->manager_id)->toBe($ps->id);
});

it('never picks a manager from another ministry', function () {
    staffMember('Other Director', $this->director, null, Ministry::factory()->create());
    $deputy = staffMember('Dee Deputy', $this->deputy, $this->works);

    expect($deputy->fresh()->manager_id)->toBeNull();
});

it('fills in the manager when the post is filled later, and moves up a level when it is vacant', function () {
    $ps = staffMember('Pat Secretary', $this->secretary, null);
    $deputy = staffMember('Dee Deputy', $this->deputy, $this->works);

    // No Director yet: the next post up.
    expect($deputy->fresh()->manager_id)->toBe($ps->id);

    $director = staffMember('Wendy Works', $this->director, $this->works);
    expect($deputy->fresh()->manager_id)->toBe($director->id);

    $director->update(['employment_status_id' => $this->terminated->id]);
    expect($deputy->fresh()->manager_id)->toBe($ps->id);
});

it('follows the employee when they move department', function () {
    $worksDirector = staffMember('Wendy Works', $this->director, $this->works);
    $roadsDirector = staffMember('Rob Roads', $this->director, $this->roads);
    $deputy = staffMember('Dee Deputy', $this->deputy, $this->works);

    $deputy->update(['department_id' => $this->roads->id]);

    expect($deputy->fresh()->manager_id)->toBe($roadsDirector->id)
        ->and($worksDirector->id)->not->toBe($roadsDirector->id);
});

it('keeps a manager chosen by hand', function () {
    $worksDirector = staffMember('Wendy Works', $this->director, $this->works);
    $ps = staffMember('Pat Secretary', $this->secretary, null);
    $deputy = staffMember('Dee Deputy', $this->deputy, $this->works);

    $deputy->update(['manager_id' => $ps->id, 'manager_set_manually' => true]);
    staffMember('Second Director', $this->director, $this->works)->update(['department_id' => $this->works->id]);
    $worksDirector->update(['employment_status_id' => $this->terminated->id]);

    expect($deputy->fresh()->manager_id)->toBe($ps->id);
});

it('updates people in a position when the position\'s "reports to" changes', function () {
    $ps = staffMember('Pat Secretary', $this->secretary, null);
    $worksDirector = staffMember('Wendy Works', $this->director, $this->works);
    $deputy = staffMember('Dee Deputy', $this->deputy, $this->works);
    expect($deputy->fresh()->manager_id)->toBe($worksDirector->id);

    $this->deputy->update(['reports_to_position_id' => $this->secretary->id]);

    expect($deputy->fresh()->manager_id)->toBe($ps->id);
});

it('feeds the default manager into the leave approval chain', function () {
    $ps = staffMember('Pat Secretary', $this->secretary, null);
    staffMember('Wendy Works', $this->director, $this->works);
    $deputy = staffMember('Dee Deputy', $this->deputy, $this->works);

    expect(app(LeaveApprovalChain::class)->for($deputy->fresh()))->toBe([
        ['type' => 'position', 'position_id' => $this->director->id, 'unit_id' => null, 'department_id' => $this->works->id, 'ministry_id' => $this->ministry->id],
    ])->and($ps->id)->toBeInt();
});

it('sets "reports to" on the position form and refuses a loop', function () {
    signInAsManagerAdmin();

    Livewire::test(EditPosition::class, ['record' => $this->secretary->id])
        ->fillForm(['reports_to_position_id' => $this->deputy->id])
        ->call('save')
        ->assertHasFormErrors(['reports_to_position_id']);

    $officer = Position::create(['name' => ['en' => 'Officer']]);

    Livewire::test(EditPosition::class, ['record' => $officer->id])
        ->fillForm(['reports_to_position_id' => $this->deputy->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($officer->fresh()->reports_to_position_id)->toBe($this->deputy->id);
});

it('chooses a manager by hand on the employee form, and switches back to the default', function () {
    signInAsManagerAdmin();
    $ps = staffMember('Pat Secretary', $this->secretary, null);
    $director = staffMember('Wendy Works', $this->director, $this->works);
    $deputy = staffMember('Dee Deputy', $this->deputy, $this->works);

    Livewire::test(EditEmployer::class, ['record' => $deputy->id])
        ->fillForm(['manager_set_manually' => true, 'manager_id' => $ps->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($deputy->fresh())->manager_id->toBe($ps->id)->manager_set_manually->toBeTrue();

    Livewire::test(ListEmployers::class)
        ->selectTableRecords([$deputy->id])
        ->callAction(TestAction::make('useDefaultManager')->table()->bulk());

    expect($deputy->fresh())->manager_id->toBe($director->id)->manager_set_manually->toBeFalse();
});

function signInAsManagerAdmin(): void
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    test()->actingAs($admin);
}
