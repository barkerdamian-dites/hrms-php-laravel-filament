<?php

namespace App\Filament\Resources;

use App\Enums\LeaveRequestStatus;
use App\Filament\Resources\LeaveRequestResource\Pages;
use App\Filament\Resources\LeaveRequestResource\RelationManagers;
use App\Models\Employer;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Ministry;
use App\Models\User;
use App\Services\LeaveApprovalService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class LeaveRequestResource extends Resource
{
    protected static ?string $model = LeaveRequest::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::DocumentDuplicate;

    protected static string|UnitEnum|null $navigationGroup = 'Leave Management';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Leave summary')
                    ->description('Balances, other leave and who else is away, to help decide this request.')
                    ->icon(Heroicon::ChartPie)
                    ->visibleOn('view')
                    ->columnSpanFull()
                    ->schema([
                        SchemaView::make('filament.leave.request-summary'),
                    ]),
                Section::make('Request Details')
                    ->schema([
                        Select::make('employer_id')
                            ->native(false)
                            ->label('Employee')
                            ->relationship('employer', 'full_name')
                            ->getOptionLabelFromRecordUsing(fn (Employer $record) => $record->getTranslation('full_name', 'en'))
                            ->required()
                            ->searchable()
                            ->preload()
                            ->helperText('The employee who is requesting time off.'),
                        Select::make('ministry_id')
                            ->native(false)
                            ->label('Ministry')
                            ->relationship('ministry', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Ministry $record) => $record->getTranslation('name', 'en'))
                            ->required()
                            ->searchable()
                            ->preload()
                            ->helperText('The ministry the employee belongs to. Leave policies are ministry-specific.'),
                        Select::make('leave_type_id')
                            ->native(false)
                            ->label('Leave Type')
                            ->relationship('leaveType', 'name')
                            ->getOptionLabelFromRecordUsing(fn (LeaveType $record) => $record->getTranslation('name', 'en'))
                            ->required()
                            ->searchable()
                            ->preload()
                            ->helperText('The category of leave being requested (e.g. Annual, Sick, Maternity).'),
                        Select::make('policy_id')
                            ->native(false)
                            ->label('Leave Policy')
                            ->relationship('policy', 'id')
                            ->getOptionLabelFromRecordUsing(fn ($record) => ($record->leaveType?->getTranslation('name', 'en') ?? "Policy #{$record->id}").' — '.($record->ministry?->getTranslation('name', 'en') ?? 'All of government'))
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->helperText('The rule set that controls approval steps, limits, and accrual for this request. Leave empty to use the policy for this leave type (the ministry\'s own one if it has one, otherwise the government-wide one).'),
                    ])
                    ->columns(2),

                Section::make('Duration')
                    ->schema([
                        Select::make('day_part')
                            ->native(false)
                            ->options([
                                'FULL_DAY' => 'Full Day',
                                'HALF_DAY_AM' => 'Half Day (AM)',
                                'HALF_DAY_PM' => 'Half Day (PM)',
                                'HOURLY' => 'Hourly',
                            ])
                            ->required()
                            ->helperText('Full Day = 8 hrs per day. Half Day AM/PM = 4 hrs. Hourly = exact hours between start and end times. This affects the calculated duration below.')
                            ->live()
                            ->afterStateUpdated(function (callable $get, callable $set) {
                                $result = self::calculateDuration($get('start_at'), $get('end_at'), $get('day_part'));
                                $set('duration_minutes', $result['minutes']);
                                $set('duration_days', $result['days']);
                            }),
                        DateTimePicker::make('start_at')
                            ->native(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (callable $get, callable $set) {
                                $result = self::calculateDuration($get('start_at'), $get('end_at'), $get('day_part'));
                                $set('duration_minutes', $result['minutes']);
                                $set('duration_days', $result['days']);
                            }),
                        DateTimePicker::make('end_at')
                            ->native(false)
                            ->required()
                            ->after('start_at')
                            ->live()
                            ->afterStateUpdated(function (callable $get, callable $set) {
                                $result = self::calculateDuration($get('start_at'), $get('end_at'), $get('day_part'));
                                $set('duration_minutes', $result['minutes']);
                                $set('duration_days', $result['days']);
                            }),
                        TextEntry::make('duration_display')
                            ->label('Calculated Duration')
                            ->state(function (callable $get): string {
                                $minutes = $get('duration_minutes');
                                $days = $get('duration_days');
                                if ($minutes === null) {
                                    return 'Select dates and day part to calculate';
                                }

                                return "{$minutes} minutes ({$days} days)";
                            }),
                        Hidden::make('duration_minutes'),
                        Hidden::make('duration_days'),
                    ])
                    ->columns(2),

                Section::make('Details')
                    ->schema([
                        Textarea::make('reason')
                            ->rows(3)
                            ->columnSpanFull(),
                        FileUpload::make('attachment_path')
                            ->label('Attachment')
                            ->disk('public')
                            ->directory('leave-attachments')
                            ->maxSize(5120)
                            ->nullable()
                            ->openable(),
                        Select::make('status')
                            ->native(false)
                            ->options(LeaveRequestStatus::labels())
                            ->disableOptionWhen(function (string $value, $record): bool {
                                if (! $record) {
                                    return false;
                                }

                                $current = $record->status;
                                $allowed = array_intersect(LeaveRequestStatus::transitions()[$current] ?? [], [LeaveRequestStatus::Submitted->value, LeaveRequestStatus::Cancelled->value]);

                                return $value !== $current && ! in_array($value, $allowed);
                            })
                            ->helperText('Approval and rejection happen through the approval steps (Approve / Reject buttons). Choose Submitted to send a draft for approval.')
                            ->default(LeaveRequestStatus::Draft->value)
                            ->required()
                            ->hiddenOn('create'),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employer', 'leaveType', 'ministry']))
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('employer.full_name')
                    ->label('Employee')
                    ->formatStateUsing(fn ($record) => $record->employer?->getTranslation('full_name', 'en'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('leaveType.name')
                    ->label('Type')
                    ->formatStateUsing(fn ($record) => $record->leaveType?->getTranslation('name', 'en'))
                    ->sortable(),
                TextColumn::make('start_at')
                    ->dateTime('M d, Y H:i')
                    ->sortable(),
                TextColumn::make('end_at')
                    ->dateTime('M d, Y H:i')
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
                    ->formatStateUsing(fn (string $state) => LeaveRequestStatus::tryFrom($state)?->label() ?? $state)
                    ->description(fn (LeaveRequest $record): ?string => ($waiting = $record->currentApproval()) ? 'Waiting on: '.$waiting->approverLabel() : null)
                    ->sortable(),
                TextColumn::make('ministry.name')
                    ->formatStateUsing(fn ($record) => $record->ministry?->getTranslation('name', 'en'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(LeaveRequestStatus::labels())
                    ->searchable()
                    ->native(false),
                SelectFilter::make('leave_type_id')
                    ->label('Leave Type')
                    ->relationship('leaveType', 'name')
                    ->searchable()
                    ->native(false)
                    ->preload(),
                SelectFilter::make('ministry_id')
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->searchable()
                    ->native(false)
                    ->preload(),
            ])
            ->recordActions([
                ...static::decisionActions(),
                Actions\ViewAction::make(),
                Actions\EditAction::make(),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * Approve and Reject buttons for the signed-in user's step, shown only when it is theirs to decide.
     *
     * @return array<int, Actions\Action>
     */
    public static function decisionActions(): array
    {
        return [
            Actions\Action::make('approve')
                ->icon(Heroicon::CheckCircle)
                ->color('success')
                ->visible(fn (LeaveRequest $record): bool => static::canDecideNow($record))
                ->modalHeading(fn (LeaveRequest $record): string => 'Approve leave: '.$record->employer?->getTranslation('full_name', 'en'))
                ->modalContent(fn (LeaveRequest $record): View => view('filament.leave.request-summary', ['request' => $record]))
                ->modalWidth(Width::FourExtraLarge)
                ->modalDescription(fn (LeaveRequest $record): string => 'Step: '.$record->currentApproval()?->approverLabel())
                ->schema([Textarea::make('comment')->rows(2)])
                ->action(function (LeaveRequest $record, array $data): void {
                    app(LeaveApprovalService::class)->approve($record->currentApproval(), auth()->user(), $data['comment'] ?? null);
                    Notification::make()->success()->title('Approved')->body(LeaveRequestStatus::tryFrom($record->fresh()->status)?->label())->send();
                }),
            Actions\Action::make('reject')
                ->icon(Heroicon::XCircle)
                ->color('danger')
                ->visible(fn (LeaveRequest $record): bool => static::canDecideNow($record))
                ->modalHeading(fn (LeaveRequest $record): string => 'Reject leave: '.$record->employer?->getTranslation('full_name', 'en'))
                ->modalContent(fn (LeaveRequest $record): View => view('filament.leave.request-summary', ['request' => $record]))
                ->modalWidth(Width::FourExtraLarge)
                ->schema([Textarea::make('comment')->label('Reason for rejection')->required()->rows(3)])
                ->action(function (LeaveRequest $record, array $data): void {
                    app(LeaveApprovalService::class)->reject($record->currentApproval(), auth()->user(), $data['comment']);
                    Notification::make()->success()->title('Rejected')->send();
                }),
        ];
    }

    public static function canDecideNow(LeaveRequest $record): bool
    {
        $approval = $record->currentApproval();

        return $approval !== null
            && auth()->user() !== null
            && app(LeaveApprovalService::class)->canDecide($approval, auth()->user());
    }

    /** Requests whose current step the user can decide. */
    public static function awaitingQuery(Builder $query, User $user): Builder
    {
        return $query->whereKey(app(LeaveApprovalService::class)->awaitingIdsFor($user));
    }

    public static function calculateDuration(?string $startAt, ?string $endAt, ?string $dayPart): array
    {
        if (! $startAt || ! $endAt || ! $dayPart) {
            return ['minutes' => null, 'days' => null];
        }

        $start = Carbon::parse($startAt);
        $end = Carbon::parse($endAt);

        if ($end->lte($start)) {
            return ['minutes' => null, 'days' => null];
        }

        $totalMinutes = match ($dayPart) {
            'HOURLY' => (int) $start->diffInMinutes($end),
            'HALF_DAY_AM', 'HALF_DAY_PM' => 240 * max(1, $start->diffInDays($end)),
            'FULL_DAY' => 480 * max(1, (int) ceil($start->diffInDays($end))),
            default => (int) $start->diffInMinutes($end),
        };

        $days = round($totalMinutes / 480, 2);

        return ['minutes' => $totalMinutes, 'days' => $days];
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ApprovalsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveRequests::route('/'),
            'create' => Pages\CreateLeaveRequest::route('/create'),
            'view' => Pages\ViewLeaveRequest::route('/{record}'),
            'edit' => Pages\EditLeaveRequest::route('/{record}/edit'),
        ];
    }
}
