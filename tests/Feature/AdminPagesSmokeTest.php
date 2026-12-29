<?php

use App\Filament\Pages\TeamChart;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    /** @var TestCase $this */
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);
});

it('loads every admin resource list and create page', function () {
    /** @var TestCase $this */
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    foreach ($panel->getResources() as $resource) {
        foreach (['index', 'create'] as $page) {
            if (! $resource::hasPage($page)) {
                continue;
            }

            $url = $resource::getUrl($page);
            $this->get($url)->assertOk();
        }
    }
});

it('loads every admin page', function () {
    /** @var TestCase $this */
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    foreach ($panel->getPages() as $page) {
        if ($page === TeamChart::class) {
            continue; // Needs a ministry, department or unit; covered in EmploymentActionUiTest.
        }

        $this->get($page::getUrl())->assertOk();
    }
});
