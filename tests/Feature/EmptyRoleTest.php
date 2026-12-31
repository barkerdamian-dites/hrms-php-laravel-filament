<?php

use App\Filament\Pages\GeneralSettingsPage;
use App\Filament\Pages\LeaveApprovalSettingsPage;
use App\Filament\Pages\SalaryProgressionSettingsPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->role = Role::create(['name' => 'no_permissions', 'guard_name' => 'web']);
    $this->user = User::factory()->create();
    $this->user->assignRole($this->role);
    $this->actingAs($this->user);
});

it('opens no admin page for a role without permissions', function () {
    $opened = collect(Route::getRoutes())
        ->filter(fn ($route): bool => in_array('GET', $route->methods()) && str_starts_with($route->uri(), 'admin/') && ! str_contains($route->uri(), '{'))
        ->map(fn ($route): string => $route->uri())
        ->filter(fn (string $uri): bool => $this->get("/{$uri}")->isOk())
        ->values()
        ->all();

    expect($opened)->toBe(['admin/no-access']);
});

it('tells them they have no access instead of redirecting forever', function () {
    $this->get('/admin')->assertRedirect(route('filament.admin.auth.no-access'));
    $this->get(route('filament.admin.auth.no-access'))
        ->assertOk()
        ->assertSee('No access yet')
        ->assertSee('employee portal')
        ->assertDontSee('Edit Profile &amp; Settings', false);
});

it('opens and saves a settings page only with its permission', function (string $page, string $permission) {
    $this->get($page::getUrl())->assertForbidden();

    $this->role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    $this->actingAs($this->user->fresh());

    Livewire::test($page)->assertOk()->call('save')->assertHasNoFormErrors();
})->with([
    [GeneralSettingsPage::class, 'View:GeneralSettingsPage'],
    [LeaveApprovalSettingsPage::class, 'View:LeaveApprovalSettingsPage'],
    [SalaryProgressionSettingsPage::class, 'View:SalaryProgressionSettingsPage'],
]);

it('takes people with some access to the first page they can open', function () {
    $this->role->givePermissionTo(Permission::findOrCreate('View:GeneralSettingsPage', 'web'));

    $this->actingAs($this->user->fresh())->get('/admin')->assertRedirect(GeneralSettingsPage::getUrl());
});
