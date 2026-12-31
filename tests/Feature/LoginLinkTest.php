<?php

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Department;
use App\Models\Employer;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->department = Department::factory()->create();
    $this->hrRole = Role::create(['name' => 'hr_officer', 'guard_name' => 'web']);
    $this->positionRole = Role::create(['name' => 'records', 'guard_name' => 'web']);
    $this->position = Position::create(['name' => ['en' => 'HR Officer']]);
    $this->position->roles()->attach($this->positionRole);
});

function employeeWithEmail(string $email, array $details = []): Employer
{
    return Employer::create([
        'full_name' => ['en' => 'Rose Webster'],
        'genre' => 'female',
        'email' => $email,
        'phone_number_1' => '+1 264 '.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => test()->department->id,
        'ministry_id' => test()->department->ministry_id,
        'position_id' => test()->position->id,
        'hire_date' => '2024-01-01',
        ...$details,
    ]);
}

it('links a new login to the employee with the same email, and gives it their position\'s access', function () {
    $this->position->roles()->detach();
    $employee = employeeWithEmail('Rose.Webster@gov.test');
    $this->position->roles()->attach($this->positionRole);
    $login = User::factory()->create(['email' => 'rose.webster@gov.test']);

    expect($employee->fresh()->user_id)->toBe($login->id)
        ->and($login->fresh()->hasRole($this->positionRole))->toBeTrue();
});

it('links a new employee to the login with the same email', function () {
    $login = User::factory()->create(['email' => 'rose@gov.test']);

    expect(employeeWithEmail('ROSE@gov.test')->user_id)->toBe($login->id)
        ->and($login->fresh()->hasRole($this->positionRole))->toBeTrue()
        ->and(employeeWithEmail('someone.else@gov.test', ['position_id' => null])->user_id)->toBeNull();
});

it('links them when an email address is corrected on either side', function () {
    $this->position->roles()->detach();
    $employee = employeeWithEmail('rose@old.test');
    $login = User::factory()->create(['email' => 'rose@gov.test']);
    $employee->update(['email' => 'rose@gov.test']);
    expect($employee->fresh()->user_id)->toBe($login->id);

    $other = employeeWithEmail('sam@gov.test');
    $otherLogin = User::factory()->create(['email' => 'typo@gov.test']);
    $otherLogin->update(['email' => 'sam@gov.test']);
    expect($other->fresh()->user_id)->toBe($otherLogin->id);
});

it('leaves links chosen or removed by hand alone', function () {
    $chosen = User::factory()->create(['email' => 'shared@gov.test']);
    $employee = employeeWithEmail('rose@gov.test', ['user_id' => $chosen->id]);
    User::factory()->create(['email' => 'rose@gov.test']);
    expect($employee->fresh()->user_id)->toBe($chosen->id);

    $employee->fresh()->update(['user_id' => null]);
    $employee->fresh()->update(['phone_number_2' => '+1 264 4970000']);
    expect($employee->fresh()->user_id)->toBeNull();
});

it('keeps the position\'s access and the chosen role when a login is saved from the user form', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);
    $this->position->roles()->detach();
    $employee = employeeWithEmail('rose@gov.test');
    $this->position->roles()->attach($this->positionRole);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Rose Webster', 'email' => 'rose@gov.test', 'password' => 'secret-pass', 'roles' => $this->hrRole->id])
        ->call('create')
        ->assertHasNoFormErrors();

    $login = User::firstWhere('email', 'rose@gov.test');
    expect($employee->fresh()->user_id)->toBe($login->id)
        ->and($login->roles->pluck('name')->sort()->values()->all())->toBe(['hr_officer', 'records']);

    Livewire::test(EditUser::class, ['record' => $login->id])
        ->fillForm(['roles' => $this->hrRole->id])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($login->fresh()->roles->pluck('name')->sort()->values()->all())->toBe(['hr_officer', 'records']);

    Livewire::test(ListUsers::class)
        ->assertTableColumnStateSet('employer.full_name', 'Rose Webster', $login)
        ->assertTableColumnStateSet('employer.full_name', null, $admin);

    // Leaving the post takes away only what the post gave.
    $employee->fresh()->update(['position_id' => null]);
    expect($login->fresh()->roles->pluck('name')->all())->toBe(['hr_officer']);
});

it('links logins that already existed when upgrading', function () {
    $this->position->roles()->detach();
    $employee = employeeWithEmail('Rose@gov.test');
    $other = employeeWithEmail('sam@gov.test');
    $login = User::factory()->create(['email' => 'rose@gov.test']);
    DB::table('employers')->update(['user_id' => null]);
    $this->position->roles()->attach($this->positionRole);
    DB::table('model_has_roles')->delete();
    DB::table('position_role_grants')->delete();

    (require glob(database_path('migrations/*_link_logins_to_employees_by_email.php'))[0])->up();

    expect($employee->fresh()->user_id)->toBe($login->id)
        ->and($other->fresh()->user_id)->toBeNull()
        ->and($login->fresh()->hasRole($this->positionRole))->toBeTrue();
});
