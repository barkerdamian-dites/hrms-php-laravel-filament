<?php

use App\Filament\Auth\ChoosePassword;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\EmployerResource\Pages\EditEmployer;
use App\Filament\Resources\PositionResource\Pages\EditPosition;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\User;
use App\Notifications\TemporaryPassword;
use App\Services\PositionAccessService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->department = Department::factory()->create();
    $this->role = Role::create(['name' => 'records', 'guard_name' => 'web']);
    $this->withAccess = Position::create(['name' => ['en' => 'Permanent Secretary']]);
    $this->withAccess->roles()->attach($this->role);
    $this->withoutAccess = Position::create(['name' => ['en' => 'Driver']]);
});

function loginStaff(Position $position, array $details = []): Employer
{
    return Employer::create([
        'full_name' => ['en' => 'Noor Webster'],
        'genre' => 'female',
        'email' => fake()->unique()->userName().'@gov.test',
        'phone_number_1' => '+1 264 '.fake()->unique()->numerify('#######'),
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'department_id' => test()->department->id,
        'ministry_id' => test()->department->ministry_id,
        'position_id' => $position->id,
        'hire_date' => '2024-01-01',
        ...$details,
    ]);
}

function loginAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate(config('filament-shield.super_admin.name'), 'web'));
    test()->actingAs($admin);

    return $admin;
}

it('creates a login and emails a temporary password when someone is hired into a position with access', function () {
    $employee = loginStaff($this->withAccess, ['email' => 'Noor@gov.test']);
    $login = User::firstWhere('email', 'noor@gov.test');

    expect($employee->user_id)->toBe($login->id)
        ->and($employee->fresh()->user_id)->toBe($login->id)
        ->and($login->name)->toBe('Noor Webster')
        ->and($login->must_change_password)->toBeTrue()
        ->and($login->hasRole($this->role))->toBeTrue();

    Notification::assertSentToTimes($login, TemporaryPassword::class, 1);
    Notification::assertSentTo($login, TemporaryPassword::class, function (TemporaryPassword $mail) use ($login): bool {
        $text = (string) $mail->toMail($login)->render();

        return Hash::check($mail->password, $login->password)
            && str_contains($text, $mail->password)
            && str_contains($text, route('filament.admin.auth.login'));
    });
});

it('creates one on promotion, but not for positions without access', function () {
    $employee = loginStaff($this->withoutAccess);
    expect($employee->fresh()->user_id)->toBeNull();

    $employee->update(['position_id' => $this->withAccess->id]);
    expect($employee->fresh()->user?->hasRole($this->role))->toBeTrue();
    Notification::assertCount(1);
});

it('creates none for someone who has left', function () {
    $status = EmploymentStatus::firstWhere('code', 'terminated')
        ?? EmploymentStatus::create(['code' => 'terminated', 'name' => ['en' => 'Terminated']]);

    expect(loginStaff($this->withAccess, ['employment_status_id' => $status->id])->fresh()->user_id)->toBeNull();
    Notification::assertNothingSent();
});

it('creates logins for the people in a position when it is given access', function () {
    loginAdmin();
    $employee = loginStaff($this->withoutAccess);

    Livewire::test(EditPosition::class, ['record' => $this->withoutAccess->id])
        ->fillForm(['roles' => [$this->role->id]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Admin login created for Noor Webster');

    expect($employee->fresh()->user->hasRole($this->role))->toBeTrue();
});

it('gives people already in a position their login overnight, once', function () {
    $this->withAccess->roles()->detach();
    $employee = loginStaff($this->withAccess);
    $this->withAccess->roles()->attach($this->role);

    $this->artisan('employment-actions:process')->assertSuccessful();
    $this->artisan('employment-actions:process')->assertSuccessful();

    expect($employee->fresh()->user_id)->not->toBeNull();
    Notification::assertCount(1);
});

it('does not bring back a login that was deleted or unlinked by hand', function () {
    $deleted = loginStaff($this->withAccess);
    $deleted->user->delete();
    $unlinked = loginStaff($this->withAccess);
    $unlinked->fresh()->update(['user_id' => null]);

    app(PositionAccessService::class)->createMissingLogins();

    expect($deleted->fresh()->user_id)->toBeNull()
        ->and($unlinked->fresh()->user_id)->toBeNull();
    Notification::assertCount(2);

    // Adding one by hand still works as before.
    $login = User::factory()->create(['email' => $deleted->email]);
    expect($deleted->fresh()->user_id)->toBe($login->id)
        ->and($deleted->fresh()->login_removed)->toBeFalse();
});

it('keeps the new login when the employee page is saved twice', function () {
    loginAdmin();
    $status = EmploymentStatus::firstWhere('code', 'active') ?? EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']]);
    $employee = loginStaff($this->withoutAccess, ['employment_status_id' => $status->id]);

    $page = Livewire::test(EditEmployer::class, ['record' => $employee->id])
        ->fillForm(['position_id' => $this->withAccess->id])
        ->call('save')
        ->assertHasNoFormErrors();
    $login = $employee->fresh()->user_id;
    $page->call('save')->assertHasNoFormErrors();

    expect($login)->not->toBeNull()
        ->and($employee->fresh()->user_id)->toBe($login);
});

it('makes them choose their own password before anything else', function () {
    $this->role->givePermissionTo(Permission::findOrCreate('View:Dashboard', 'web'));
    $login = loginStaff($this->withAccess)->user;
    $login->forceFill(['password' => 'temporary1'])->save();
    $this->actingAs($login);

    $this->get('/admin')->assertRedirect(route('filament.admin.auth.choose-password'));
    $this->get(route('filament.admin.auth.choose-password'))->assertOk()->assertSee('Choose your password');

    $page = Livewire::test(ChoosePassword::class);
    $page->fillForm(['password' => 'temporary1', 'passwordConfirmation' => 'temporary1'])->call('save')->assertHasFormErrors(['password']);
    $page->fillForm(['password' => 'my-own-pass', 'passwordConfirmation' => 'different'])->call('save')->assertHasFormErrors(['password']);
    $page->fillForm(['password' => 'my-own-pass', 'passwordConfirmation' => 'my-own-pass'])->call('save')->assertHasNoFormErrors()->assertRedirect();

    expect(Hash::check('my-own-pass', $login->fresh()->password))->toBeTrue()
        ->and($login->fresh()->must_change_password)->toBeFalse();
    $this->actingAs($login->fresh())->get(Dashboard::getUrl())->assertOk();
});

it('leaves everyone else alone', function () {
    loginAdmin();

    $this->get(Dashboard::getUrl())->assertOk();
    Livewire::test(ChoosePassword::class)->assertRedirect();
});

it('sends a new temporary password from the users list', function () {
    $admin = loginAdmin();
    $user = User::factory()->create();

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('emailTemporaryPassword')->table($admin))
        ->callAction(TestAction::make('emailTemporaryPassword')->table($user))
        ->assertNotified('Temporary password sent');

    Notification::assertSentTo($user, TemporaryPassword::class, fn (TemporaryPassword $mail): bool => Hash::check($mail->password, $user->fresh()->password));
    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('says so and keeps going when the email cannot be sent', function () {
    loginAdmin();
    $user = User::factory()->create();
    $employee = loginStaff($this->withoutAccess);
    $this->mock(Dispatcher::class)->shouldReceive('sendNow')->andThrow(new RuntimeException('Mail server down'));

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('emailTemporaryPassword')->table($user))
        ->assertNotified('The email could not be sent');
    expect($user->fresh()->password)->toBe($user->password);

    $employee->update(['position_id' => $this->withAccess->id]);
    expect($employee->fresh()->user_id)->not->toBeNull();
});
