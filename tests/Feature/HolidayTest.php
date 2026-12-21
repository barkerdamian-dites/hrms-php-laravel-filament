<?php

use App\Filament\Resources\HolidayResource\Pages\ListHolidays;
use App\Filament\Widgets\HolidaysWidget;
use App\Models\Holiday;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2027-03-10');

    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']));
    $this->actingAs($admin);

    $this->newYear = Holiday::create(['date' => '2027-01-01', 'name' => ['en' => "New Year's Day", 'ar' => 'رأس السنة']]);
    $this->labourDay = Holiday::create(['date' => '2027-05-01', 'name' => ['en' => 'Labour Day']]);
    $this->lastYear = Holiday::create(['date' => '2026-12-25', 'name' => ['en' => 'Christmas Day']]);
});

afterEach(fn () => Carbon::setTestNow());

it('lists this year\'s holidays in date order', function () {
    Livewire::test(ListHolidays::class)
        ->assertCanSeeTableRecords([$this->newYear, $this->labourDay], inOrder: true)
        ->assertCanNotSeeTableRecords([$this->lastYear])
        ->set('activeTab', '2026')
        ->assertCanSeeTableRecords([$this->lastYear])
        ->assertCanNotSeeTableRecords([$this->newYear]);
});

it('adds a holiday with just a date and a name', function () {
    Livewire::test(ListHolidays::class)
        ->callAction('create', ['date' => '2027-07-14', 'name' => ['en' => 'National Day']])
        ->assertHasNoFormErrors();

    expect(Holiday::whereDate('date', '2027-07-14')->sole()->getTranslation('name', 'en'))->toBe('National Day');
});

it('refuses a second holiday on the same date', function () {
    Livewire::test(ListHolidays::class)
        ->callAction('create', ['date' => '2027-05-01', 'name' => ['en' => 'May Day']])
        ->assertHasFormErrors(['date']);

    expect(Holiday::count())->toBe(3);
});

it('edits and removes a holiday from the list', function () {
    Livewire::test(ListHolidays::class)
        ->callAction(TestAction::make('edit')->table($this->labourDay), ['date' => '2027-05-03', 'name' => ['en' => 'Labour Day (observed)']])
        ->assertHasNoFormErrors()
        ->callAction(TestAction::make('delete')->table($this->newYear));

    expect($this->labourDay->fresh()->date->toDateString())->toBe('2027-05-03')
        ->and($this->labourDay->fresh()->getTranslation('name', 'en'))->toBe('Labour Day (observed)')
        ->and($this->newYear->fresh())->toBeNull();
});

it('copies holidays to next year, skipping dates that already have one', function () {
    Holiday::create(['date' => '2028-05-01', 'name' => ['en' => 'Labour Day']]);

    Livewire::test(ListHolidays::class)
        ->selectTableRecords([$this->newYear, $this->labourDay])
        ->callAction(TestAction::make('copyToNextYear')->table()->bulk())
        ->assertNotified('1 holiday copied to next year');

    $copy = Holiday::whereDate('date', '2028-01-01')->sole();

    expect($copy->getTranslation('name', 'ar'))->toBe('رأس السنة')
        ->and(Holiday::whereYear('date', 2028)->count())->toBe(2);
});

it('shows upcoming holidays on the dashboard', function () {
    Livewire::test(HolidaysWidget::class)
        ->assertCanSeeTableRecords([$this->labourDay])
        ->assertCanNotSeeTableRecords([$this->newYear, $this->lastYear]);
});

it('returns holiday dates in a range for attendance', function () {
    expect(Holiday::datesBetween(Carbon::parse('2026-12-01'), Carbon::parse('2027-01-31')))
        ->toEqualCanonicalizing(['2026-12-25', '2027-01-01']);
});

it('always shows the bulk buttons, disabled until holidays are ticked', function () {
    Livewire::test(ListHolidays::class)
        ->assertSee('Copy to next year')
        ->assertSee('Delete selected')
        ->assertSeeHtml('x-bind:disabled="! getSelectedRecordsCount()"')
        ->assertSeeHtml('x-show="true"');
});
