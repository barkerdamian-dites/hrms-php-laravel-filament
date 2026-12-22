<?php

namespace App\Filament\Employee\Pages;

use App\Enums\LeaveRequestStatus;
use App\Models\LeaveRequest;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/** Every leave request the signed-in employee has made. Opened from the dashboard; not listed in the navigation. */
class LeaveHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.employee.pages.leave-history';

    protected static ?string $title = 'My leave history';

    protected static bool $shouldRegisterNavigation = false;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('dashboard')
                ->label('Back to dashboard')
                ->icon(Heroicon::ArrowLeft)
                ->color('gray')
                ->url(Dashboard::getUrl()),
            Action::make('request')
                ->label('Request leave')
                ->icon(Heroicon::CalendarDays)
                ->url(SubmitLeaveRequest::getUrl()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                LeaveRequest::query()
                    ->with('leaveType')
                    ->where('employer_id', Auth::guard('employer')->id())
                    ->latest('created_at')
            )
            ->columns([
                TextColumn::make('leaveType.name')
                    ->label('Type')
                    ->formatStateUsing(fn ($record) => $record->leaveType?->getTranslation('name', app()->getLocale())
                        ?: $record->leaveType?->getTranslation('name', 'en')
                    ),
                TextColumn::make('start_at')
                    ->label('From')
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('end_at')
                    ->label('To')
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('duration_days')
                    ->label('Duration')
                    ->sortable()
                    ->formatStateUsing(function ($record) {
                        if (! $record->duration_minutes) {
                            return '—';
                        }
                        if ($record->leaveType?->default_unit === 'HOUR') {
                            $hours = round($record->duration_minutes / 60, 1);

                            return $hours == 1 ? '1 hr' : "{$hours} hrs";
                        }
                        $days = round($record->duration_minutes / 480, 2);

                        return $days == 1 ? '1 day' : "{$days} days";
                    }),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => LeaveRequestStatus::tryFrom($state)?->color() ?? 'gray')
                    ->formatStateUsing(fn (string $state) => LeaveRequestStatus::tryFrom($state)?->label() ?? $state),
                TextColumn::make('created_at')
                    ->label('Submitted')
                    ->date('M d, Y')
                    ->sortable(),
            ])
            ->defaultPaginationPageOption(10)
            ->paginated([5, 10, 25])
            ->emptyStateHeading('No leave requests yet')
            ->emptyStateDescription('Your submitted leave requests will appear here.')
            ->emptyStateIcon(Heroicon::DocumentText);
    }
}
