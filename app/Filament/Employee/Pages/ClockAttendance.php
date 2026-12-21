<?php

namespace App\Filament\Employee\Pages;

use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Models\AttendanceEvent;
use App\Models\Employer;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Clock in and out from the employee portal. Attendance is recorded by time only: no photo or selfie is ever asked for or stored.
 */
class ClockAttendance extends Page
{
    protected string $view = 'filament.employee.pages.clock-attendance';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Clock;

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Clock Attendance';

    protected static ?string $navigationLabel = 'Clock In / Out';

    private function getEmployee(): Employer
    {
        return auth()->guard('employer')->user();
    }

    private function getLastEvent(): ?AttendanceEvent
    {
        return AttendanceEvent::where('employer_id', $this->getEmployee()->id)
            ->whereDate('event_at', today())
            ->where('is_valid', true)
            ->latest('event_at')
            ->first();
    }

    public function isClockedIn(): bool
    {
        $last = $this->getLastEvent();

        return $last && $last->event_type === AttendanceEventType::In->value;
    }

    public function getTodayEvents()
    {
        return AttendanceEvent::where('employer_id', $this->getEmployee()->id)
            ->whereDate('event_at', today())
            ->where('is_valid', true)
            ->orderBy('event_at')
            ->get();
    }

    public function clock(): void
    {
        $employee = $this->getEmployee();
        $nextType = $this->isClockedIn()
            ? AttendanceEventType::Out
            : AttendanceEventType::In;

        AttendanceEvent::create([
            'employer_id' => $employee->id,
            'ministry_id' => $employee->ministry_id,
            'source' => AttendanceEventSource::Mobile->value,
            'event_type' => $nextType->value,
            'event_at' => now(),
        ]);

        Notification::make()
            ->title($nextType === AttendanceEventType::In ? 'Clocked In' : 'Clocked Out')
            ->body('Attendance recorded at '.now()->format('h:i A'))
            ->success()
            ->send();
    }
}
