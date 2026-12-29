<?php

namespace App\Filament\Widgets;

use App\Models\Department;
use App\Models\Employer;
use App\Models\LeaveRequest;
use App\Models\Ministry;
use App\Models\Unit;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class HomeStatic extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static ?string $title = '';

    protected function getStats(): array
    {
        return [
            Stat::make('Ministries', number_format(Ministry::count()))->icon('heroicon-s-building-office'),
            Stat::make('Departments', number_format(Department::count()))->icon('heroicon-s-rectangle-group'),
            Stat::make('Units', number_format(Unit::count()))->icon('heroicon-s-squares-2x2'),
            Stat::make('Employees', number_format(Employer::count()))->icon('heroicon-s-user-group'),
            Stat::make('Leave Requests', number_format(LeaveRequest::count()))->icon('heroicon-s-document-duplicate'),
        ];
    }

    protected function getHeading(): ?string
    {
        return 'Overview';
    }

    public function getColumns(): int|array
    {
        return [
            'md' => 4,
            'xl' => 4,
        ];
    }
}
