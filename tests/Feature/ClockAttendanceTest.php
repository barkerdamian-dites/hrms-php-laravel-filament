<?php

use App\Enums\AttendanceEventType;
use App\Filament\Employee\Pages\ClockAttendance;
use App\Models\AttendanceEvent;
use App\Models\Employer;
use App\Models\EmploymentStatus;
use App\Models\Ministry;
use App\Models\Position;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function clockingEmployee(): Employer
{
    return Employer::create([
        'full_name' => ['en' => 'Casey Clock'],
        'genre' => 'female',
        'email' => 'casey@example.com',
        'phone_number_1' => '+1 264 5550101',
        'date_of_birth' => '1990-01-01',
        'marital_status' => 'single',
        'emergency_contact' => [],
        'ministry_id' => Ministry::factory()->create()->id,
        'position_id' => Position::create(['name' => ['en' => 'Clerk']])->id,
        'employment_status_id' => EmploymentStatus::create(['code' => 'active', 'name' => ['en' => 'Active']])->id,
        'hire_date' => '2024-01-01',
    ]);
}

it('clocks in and out without asking for a photo', function () {
    $employee = clockingEmployee();
    Livewire::actingAs($employee, 'employer');

    Livewire::test(ClockAttendance::class)
        ->assertDontSee('Selfie')
        ->assertDontSee('type="file"', escape: false)
        ->call('clock')
        ->assertHasNoErrors()
        ->call('clock');

    expect(AttendanceEvent::where('employer_id', $employee->id)->orderBy('id')->pluck('event_type')->all())
        ->toBe([AttendanceEventType::In->value, AttendanceEventType::Out->value]);
});

it('has nowhere to store a selfie', function () {
    expect(Schema::hasColumn('attendance_events', 'selfie_path'))->toBeFalse()
        ->and((new AttendanceEvent)->getFillable())->not->toContain('selfie_path');
});
