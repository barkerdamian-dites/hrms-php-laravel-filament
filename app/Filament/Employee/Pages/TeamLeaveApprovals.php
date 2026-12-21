<?php

namespace App\Filament\Employee\Pages;

use App\Models\Employer;
use App\Models\LeaveRequest;
use App\Services\LeaveApprovalService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leave requests from the signed-in employee's team (or the team of someone they are acting for)
 * that are waiting on their line-manager approval.
 */
class TeamLeaveApprovals extends Page implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    protected string $view = 'filament.employee.pages.team-approvals';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::CalendarDays;

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Team Leave';

    public static function shouldRegisterNavigation(): bool
    {
        $manager = static::manager();

        return $manager !== null && (Employer::whereIn('manager_id', static::managerIds($manager))->exists() || static::awaitingQuery($manager)->exists());
    }

    public static function getNavigationBadge(): ?string
    {
        $manager = static::manager();
        $count = $manager ? static::awaitingQuery($manager)->count() : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    private static function manager(): ?Employer
    {
        return auth()->guard('employer')->user();
    }

    /** @return array<int, int> The employee and anyone they are acting for. */
    private static function managerIds(Employer $manager): array
    {
        return [$manager->id, ...$manager->coveredEmployerIds()];
    }

    /** Requests whose current step this employee can decide (as holder, named approver or acting for one). */
    public static function awaitingQuery(Employer $manager): Builder
    {
        return LeaveRequest::query()->whereKey(app(LeaveApprovalService::class)->awaitingIdsFor($manager));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => static::awaitingQuery(static::manager())->with(['employer', 'leaveType']))
            ->defaultSort('start_at')
            ->emptyStateHeading('Nothing waiting for you')
            ->emptyStateDescription('Leave requests from your team that need your approval appear here.')
            ->columns([
                TextColumn::make('employer.full_name')
                    ->label('Employee')
                    ->formatStateUsing(fn (LeaveRequest $record): string => $record->employer->getTranslation('full_name', 'en')),
                TextColumn::make('leaveType.name')
                    ->label('Type')
                    ->formatStateUsing(fn (LeaveRequest $record): ?string => $record->leaveType?->getTranslation('name', 'en')),
                TextColumn::make('start_at')->label('From')->date('D, j M Y'),
                TextColumn::make('end_at')->label('To')->date('D, j M Y'),
                TextColumn::make('duration_days')->label('Days'),
                TextColumn::make('reason')->limit(60)->tooltip(fn (LeaveRequest $record): ?string => $record->reason)->placeholder('—'),
            ])
            ->recordActions([
                Action::make('approve')
                    ->icon(Heroicon::CheckCircle)
                    ->color('success')
                    ->modalHeading(fn (LeaveRequest $record): string => 'Approve leave: '.$record->employer->getTranslation('full_name', 'en'))
                    ->modalContent(fn (LeaveRequest $record): View => view('filament.leave.request-summary', ['request' => $record]))
                    ->modalWidth(Width::FourExtraLarge)
                    ->schema([Textarea::make('comment')->rows(2)])
                    ->action(function (LeaveRequest $record, array $data): void {
                        app(LeaveApprovalService::class)->approve($record->currentApproval(), static::manager(), $data['comment'] ?? null);
                        Notification::make()->title('Approved')->success()->send();
                    }),
                Action::make('reject')
                    ->icon(Heroicon::XCircle)
                    ->color('danger')
                    ->modalHeading(fn (LeaveRequest $record): string => 'Reject leave: '.$record->employer->getTranslation('full_name', 'en'))
                    ->modalContent(fn (LeaveRequest $record): View => view('filament.leave.request-summary', ['request' => $record]))
                    ->modalWidth(Width::FourExtraLarge)
                    ->schema([Textarea::make('comment')->label('Reason for rejection')->required()->rows(3)])
                    ->action(function (LeaveRequest $record, array $data): void {
                        app(LeaveApprovalService::class)->reject($record->currentApproval(), static::manager(), $data['comment']);
                        Notification::make()->title('Rejected')->success()->send();
                    }),
            ]);
    }
}
