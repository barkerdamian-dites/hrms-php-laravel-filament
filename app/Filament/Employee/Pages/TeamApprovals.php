<?php

namespace App\Filament\Employee\Pages;

use App\Enums\ApprovalStatus;
use App\Enums\ApproverType;
use App\Enums\EmploymentActionStatus;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Services\EmploymentActionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Employment actions for the signed-in employee's direct reports that are waiting on their approval.
 */
class TeamApprovals extends Page implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    protected string $view = 'filament.employee.pages.team-approvals';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::InboxArrowDown;

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Team Approvals';

    public static function shouldRegisterNavigation(): bool
    {
        $manager = static::manager();

        return $manager !== null && Employer::whereIn('manager_id', [$manager->id, ...$manager->coveredEmployerIds()])->exists();
    }

    public static function getNavigationBadge(): ?string
    {
        $manager = static::manager();

        if (! $manager) {
            return null;
        }

        $count = static::awaitingQuery($manager)->count();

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

    /** Pending actions whose current step is this manager's. */
    public static function awaitingQuery(Employer $manager): Builder
    {
        return EmploymentAction::query()
            ->where('status', EmploymentActionStatus::Pending)
            ->where('employer_id', '!=', $manager->id)
            ->whereHas('approvals', fn (Builder $approvals) => $approvals
                ->where('status', ApprovalStatus::Pending)
                ->where('approver_type', ApproverType::DirectManager)
                ->whereIn('manager_employer_id', [$manager->id, ...$manager->coveredEmployerIds()])
                ->whereRaw('step = (select min(a.step) from employment_action_approvals a where a.employment_action_id = employment_action_approvals.employment_action_id and a.status = ?)', [ApprovalStatus::Pending->value]));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => static::awaitingQuery(static::manager())->with(['employer', 'toPosition', 'toDepartment', 'toUnit']))
            ->emptyStateHeading('Nothing waiting for you')
            ->emptyStateDescription('Promotions, transfers and other actions for your team that need your approval appear here.')
            ->columns([
                TextColumn::make('employer.full_name')
                    ->label('Employee')
                    ->formatStateUsing(fn (EmploymentAction $record): string => $record->employer->getTranslation('full_name', 'en')),
                TextColumn::make('type')->badge(),
                TextColumn::make('details')
                    ->state(fn (EmploymentAction $record): string => collect([
                        $record->toPosition?->getTranslation('name', 'en'),
                        $record->toUnit?->displayName(),
                        $record->toDepartment?->displayName(),
                        $record->pay_percentage !== null ? $record->pay_percentage.'% pay' : null,
                    ])->filter()->implode(' · ') ?: '—')
                    ->wrap(),
                TextColumn::make('effective_from')->label('Start')->date(),
                TextColumn::make('effective_to')->label('End')->date()->placeholder('—'),
                TextColumn::make('reason')->limit(60)->tooltip(fn (EmploymentAction $record): ?string => $record->reason)->placeholder('—'),
            ])
            ->recordActions([
                Action::make('approve')
                    ->icon(Heroicon::CheckCircle)
                    ->color('success')
                    ->modalHeading(fn (EmploymentAction $record): string => 'Approve: '.$record->summary())
                    ->schema([Textarea::make('comment')->rows(2)])
                    ->action(function (EmploymentAction $record, array $data): void {
                        app(EmploymentActionService::class)->approve($record->currentApproval(), static::manager(), $data['comment'] ?? null);
                        Notification::make()->title('Approved')->success()->send();
                    }),
                Action::make('reject')
                    ->icon(Heroicon::XCircle)
                    ->color('danger')
                    ->modalHeading(fn (EmploymentAction $record): string => 'Reject: '.$record->summary())
                    ->schema([Textarea::make('comment')->label('Reason for rejection')->required()->rows(3)])
                    ->action(function (EmploymentAction $record, array $data): void {
                        app(EmploymentActionService::class)->reject($record->currentApproval(), static::manager(), $data['comment']);
                        Notification::make()->title('Rejected')->success()->send();
                    }),
            ]);
    }
}
