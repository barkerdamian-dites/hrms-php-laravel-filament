<?php

namespace App\Filament\Employee\Pages;

use App\Models\Applicant;
use App\Models\Employer;
use App\Services\HiringWorkflowService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Job applications waiting at a hiring stage the signed-in employee decides, by position or by name.
 */
class HiringApprovals extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.employee.pages.team-approvals';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::UserPlus;

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'Job Applications';

    public static function shouldRegisterNavigation(): bool
    {
        $employee = static::employee();

        return $employee !== null && static::awaitingQuery($employee)->exists();
    }

    public static function getNavigationBadge(): ?string
    {
        $employee = static::employee();
        $count = $employee ? static::awaitingQuery($employee)->count() : 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    private static function employee(): ?Employer
    {
        return auth()->guard('employer')->user();
    }

    public static function awaitingQuery(Employer $employee): Builder
    {
        return Applicant::query()->whereKey(app(HiringWorkflowService::class)->awaitingIdsFor($employee));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => static::awaitingQuery(static::employee())->with(['jobPosition.ministry', 'approvals', 'documents']))
            ->defaultSort('created_at')
            ->emptyStateHeading('Nothing waiting for you')
            ->emptyStateDescription('Job applications that need your decision appear here.')
            ->columns([
                TextColumn::make('first_name')
                    ->label('Applicant')
                    ->formatStateUsing(fn (Applicant $record): string => $record->full_name),
                TextColumn::make('jobPosition.title')->label('Job opening')->wrap(),
                TextColumn::make('stage')
                    ->badge()
                    ->color('warning')
                    ->state(fn (Applicant $record): ?string => $record->currentApproval()?->name),
                TextColumn::make('created_at')->label('Applied')->date('j M Y'),
            ])
            ->recordActions([
                static::decisionAction('approve')
                    ->label('Review and approve')
                    ->icon(Heroicon::CheckCircle)
                    ->color('success')
                    ->schema([Textarea::make('comment')->rows(2)])
                    ->action(function (Applicant $record, array $data): void {
                        app(HiringWorkflowService::class)->approve($record, static::employee(), $data['comment'] ?? null);
                        Notification::make()->title('Approved')->success()->send();
                    }),
                static::decisionAction('reject')
                    ->icon(Heroicon::XCircle)
                    ->color('danger')
                    ->modalDescription('This ends the application. It cannot be undone.')
                    ->schema([Textarea::make('comment')->label('Reason for rejection')->required()->rows(3)])
                    ->action(function (Applicant $record, array $data): void {
                        app(HiringWorkflowService::class)->reject($record, static::employee(), $data['comment']);
                        Notification::make()->title('Rejected')->success()->send();
                    }),
            ]);
    }

    private static function decisionAction(string $name): Action
    {
        return Action::make($name)
            ->modalHeading(fn (Applicant $record): string => str($name)->title().' '.$record->full_name.': '.$record->currentApproval()?->name)
            ->modalContent(fn (Applicant $record): View => view('filament.applicants.summary', ['applicant' => $record]))
            ->modalWidth(Width::FiveExtraLarge);
    }
}
