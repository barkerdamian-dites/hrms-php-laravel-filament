<?php

namespace App\Filament\Resources;

use App\Enums\LeaveAccrualStartRule;
use App\Enums\LeaveAccrualUnit;
use App\Filament\Resources\LeavePolicyResource\Pages;
use App\Models\Department;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Models\Ministry;
use App\Models\Position;
use BackedEnum;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use UnitEnum;

class LeavePolicyResource extends Resource
{
    protected static ?string $model = LeavePolicy::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::ShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = 'Leave Management';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Policy Assignment')
                    ->compact()
                    ->schema([
                        Select::make('leave_type_id')
                            ->native(false)
                            ->label('Leave Type')
                            ->relationship('leaveType', 'name')
                            ->getOptionLabelFromRecordUsing(fn (LeaveType $record) => $record->getTranslation('name', 'en'))
                            ->required()
                            ->rules([
                                fn (Get $get, ?LeavePolicy $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                    $ministryId = $get('for_one_ministry') ? $get('ministry_id') : null;
                                    $taken = LeavePolicy::query()
                                        ->where('leave_type_id', $value)
                                        ->when($ministryId, fn ($query) => $query->where('ministry_id', $ministryId), fn ($query) => $query->whereNull('ministry_id'))
                                        ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                                        ->exists();

                                    if ($taken) {
                                        $fail($ministryId ? 'This ministry already has its own policy for this leave type.' : 'There is already a government-wide policy for this leave type.');
                                    }
                                },
                            ])
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => $set('accrual_unit', self::accrualUnit($get)?->countedIn(LeaveType::find($state)?->default_unit === 'HOUR')->value)),
                        Toggle::make('for_one_ministry')
                            ->label('Just for one ministry')
                            ->helperText('Off: the policy applies across all of government. On: it replaces the government-wide policy for one ministry only.')
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(fn (Toggle $component, ?LeavePolicy $record) => $component->state($record?->ministry_id !== null))
                            ->afterStateUpdated(fn (bool $state, Set $set) => $state ? null : $set('ministry_id', null)),
                        Select::make('ministry_id')
                            ->native(false)
                            ->label('Ministry')
                            ->relationship('ministry', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Ministry $record) => $record->getTranslation('name', 'en'))
                            ->visible(fn (Get $get): bool => (bool) $get('for_one_ministry'))
                            ->required(fn (Get $get): bool => (bool) $get('for_one_ministry'))
                            ->searchable()
                            ->preload(),
                    ]),

                Section::make('Accrual Settings')
                    ->compact()
                    ->description('How does this employee earn leave? Turn on accrual and the system will automatically give employees their leave balance based on the rules below. No manual work needed.')
                    ->schema([
                        Toggle::make('accrual_enabled')
                            ->label('Enable Accrual')
                            ->reactive()
                            ->columnSpanFull()
                            ->helperText('Turn on so employees automatically get a leave balance. Turn off for leave types with no balance limit, like unpaid leave.'),
                        ToggleButtons::make('accrual_unit')
                            ->label('How is it given?')
                            ->options(fn (Get $get): array => LeaveAccrualUnit::choices(self::accrualUnit($get)?->isHours() ?? LeaveType::find($get('leave_type_id'))?->default_unit === 'HOUR'))
                            ->icons(fn (ToggleButtons $component): array => array_combine(array_keys($component->getOptions()), [Heroicon::Gift, Heroicon::CalendarDays]))
                            ->inline()
                            ->nullable()
                            ->required(fn ($get) => $get('accrual_enabled'))
                            ->live()
                            ->afterStateUpdated(function (mixed $state, mixed $old, Get $get, Set $set): void {
                                [$from, $to] = [self::toAccrualUnit($old), self::toAccrualUnit($state)];

                                if ($from && $to && $from->isUpfront() !== $to->isUpfront() && is_numeric($get('accrual_rate'))) {
                                    $set('accrual_rate', $to->isUpfront() ? round($get('accrual_rate') * 12, 2) : round($get('accrual_rate') / 12, 4));
                                }
                            })
                            ->columnSpanFull()
                            ->helperText('All at once: the full amount is there from the first day of each leave year. A part each month: it builds up after each full month, starting from 0 each year.'),
                        TextInput::make('accrual_rate')
                            ->label(fn (Get $get): string => match (self::accrualUnit($get)) {
                                LeaveAccrualUnit::DayPerYear => 'Days each year',
                                LeaveAccrualUnit::HourPerYear => 'Hours each year',
                                LeaveAccrualUnit::DayPerMonth => 'Days each month',
                                LeaveAccrualUnit::HourPerMonth => 'Hours each month',
                                default => 'Amount',
                            })
                            ->numeric()
                            ->nullable()
                            ->required(fn ($get) => $get('accrual_enabled')),
                        Select::make('accrual_start_rule')
                            ->native(false)
                            ->options(LeaveAccrualStartRule::labels())
                            ->nullable()
                            ->required(fn ($get) => $get('accrual_enabled'))
                            ->live()
                            ->helperText('When does the employee start earning leave? From their hire date, after their probation ends, or on a fixed date every year (e.g. Jan 1).'),
                        TextInput::make('accrual_start_month_day')
                            ->label('Fixed Start Date (MM-DD)')
                            ->placeholder('01-01')
                            ->maxLength(5)
                            ->nullable()
                            ->required(fn ($get) => $get('accrual_start_rule') === 'FIXED_DATE')
                            ->rules(['nullable', 'regex:/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])/'])
                            ->helperText('The date leave resets every year for all employees. Format: MM-DD. e.g. 01-01 = every January 1st.'),
                        TextInput::make('annual_cap')
                            ->label('Annual Cap (days)')
                            ->numeric()
                            ->nullable()
                            ->helperText('The most leave an employee can earn in one year. Leave empty for no limit.'),
                    ])
                    ->columns(['default' => 1, 'xl' => 2]),

                Section::make('Carryover Settings')
                    ->compact()
                    ->description('What happens to unused leave when an employee\'s leave year ends? By default it expires. Turn on carryover to let employees keep some or all of it for next year.')
                    ->schema([
                        Toggle::make('carryover_enabled')
                            ->label('Enable Carryover')
                            ->reactive()
                            ->helperText('Off = unused leave expires when the leave year ends. On = it is added to the next leave year automatically.'),
                        TextInput::make('carryover_cap')
                            ->label('Carryover Cap (days)')
                            ->numeric()
                            ->nullable()
                            ->helperText('Max days that can roll over. e.g. 5 = only 5 days carry over, the rest expire. Leave empty to carry over everything.'),
                        TextInput::make('carryover_expiry_date')
                            ->label('Carried Leave Expires On (MM-DD)')
                            ->placeholder('03-31')
                            ->nullable()
                            ->rules(['nullable', 'regex:/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/'])
                            ->helperText('Carried days expire on this date. e.g. 03-31 = employees can use them up to and including 31 March. Leave empty if carried leave never expires.'),
                    ])
                    ->columns(1),

                Section::make('Request Rules')
                    ->compact()
                    ->schema([
                        Toggle::make('allow_hourly')
                            ->label('Allow Hourly Requests')
                            ->helperText('If on, employees can submit leave in exact hours (e.g. 2 hours for a doctor visit). Requires the leave type unit to support hours.'),
                        Toggle::make('allow_half_day')
                            ->label('Allow Half-Day')
                            ->helperText('If on, employees can request just the morning (AM) or afternoon (PM) instead of a full day.'),
                        TextInput::make('min_request_unit_minutes')
                            ->label('Minimum Request (minutes)')
                            ->numeric()
                            ->default(0)
                            ->minValue(0)
                            ->helperText('The shortest leave request allowed, in minutes. E.g. 60 = no requests under 1 hour. 480 = must take at least a full 8-hour day. Set to 0 for no minimum.'),
                    ])
                    ->columns(3),

                Section::make('Approval')
                    ->compact()
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('requires_approval')
                            ->label('Needs approval')
                            ->default(true)
                            ->live()
                            ->helperText('If on, requests go through the employee\'s leave approval chain (their managers up to the head of their department or ministry), then the final approval below. Each employee\'s chain can be changed on their employee page. If off, requests are approved straight away.'),
                        ToggleButtons::make('final_approver')
                            ->label('Final approval')
                            ->visible(fn (Get $get): bool => (bool) $get('requires_approval'))
                            ->options([
                                LeavePolicy::FINAL_UNIT_HEAD => 'Head of department',
                                LeavePolicy::FINAL_ROLE => 'A role (e.g. HR)',
                                LeavePolicy::FINAL_POSITION => 'A position (e.g. Permanent Secretary)',
                            ])
                            ->icons([
                                LeavePolicy::FINAL_UNIT_HEAD => Heroicon::BuildingOffice,
                                LeavePolicy::FINAL_ROLE => Heroicon::UserGroup,
                                LeavePolicy::FINAL_POSITION => Heroicon::Briefcase,
                            ])
                            ->inline()
                            ->default(LeavePolicy::FINAL_ROLE)
                            ->required()
                            ->live()
                            ->helperText(fn (Get $get): string => match ($get('final_approver')) {
                                LeavePolicy::FINAL_UNIT_HEAD => 'Approval stops with the head of the employee\'s department or ministry.',
                                LeavePolicy::FINAL_POSITION => 'After the employee\'s chain, whoever holds this position (or is acting in it) gives final approval.',
                                default => 'After the employee\'s chain, someone with this role gives final approval.',
                            }),
                        Select::make('final_role_id')
                            ->label('Role')
                            ->visible(fn (Get $get): bool => $get('requires_approval') && $get('final_approver') === LeavePolicy::FINAL_ROLE)
                            ->native(false)
                            ->options(fn (): array => Role::query()->where('name', '!=', Utils::getSuperAdminName())->orderBy('name')->get()->mapWithKeys(fn (Role $role): array => [$role->id => Str::headline($role->name)])->all())
                            ->live()
                            ->required(),
                        ApprovalWorkflowResource::roleScopeSelect('employee', fn (Get $get): bool => $get('requires_approval') && $get('final_approver') === LeavePolicy::FINAL_ROLE, 'final_role_scope', 'final_role_id'),
                        Grid::make(['default' => 1, 'sm' => 3])
                            ->visible(fn (Get $get): bool => $get('requires_approval') && $get('final_approver') === LeavePolicy::FINAL_POSITION)
                            ->schema([
                                Select::make('final_position_id')
                                    ->label('Position')
                                    ->native(false)
                                    ->searchable()
                                    ->options(fn (): array => Position::all()->mapWithKeys(fn (Position $position): array => [$position->id => $position->getTranslation('name', 'en')])->all())
                                    ->required(),
                                Select::make('final_ministry_id')
                                    ->label('In')
                                    ->native(false)
                                    ->searchable()
                                    ->placeholder('The employee\'s own ministry')
                                    ->options(fn (): array => Ministry::query()->hierarchyOrder()->get()->mapWithKeys(fn (Ministry $ministry): array => [$ministry->id => $ministry->displayName()])->all())
                                    ->live()
                                    ->afterStateUpdated(function (Set $set): void {
                                        $set('final_department_id', null);
                                        $set('final_unit_id', null);
                                    }),
                                Select::make('final_department_id')
                                    ->label('Department')
                                    ->native(false)
                                    ->placeholder('Whole ministry')
                                    ->visible(fn (Get $get): bool => filled($get('final_ministry_id')))
                                    ->options(fn (Get $get): array => Department::where('ministry_id', $get('final_ministry_id'))->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->displayName()])->all())
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('final_unit_id', null)),
                                UnitResource::select('final_unit_id', 'final_department_id')
                                    ->placeholder('Whole department')
                                    ->dehydratedWhenHidden(),
                            ]),
                    ]),
            ]);
    }

    private static function accrualUnit(Get $get): ?LeaveAccrualUnit
    {
        return self::toAccrualUnit($get('accrual_unit'));
    }

    private static function toAccrualUnit(mixed $state): ?LeaveAccrualUnit
    {
        return $state instanceof LeaveAccrualUnit ? $state : LeaveAccrualUnit::tryFrom((string) $state);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('applies_to')
                    ->label('Applies to')
                    ->state(fn (LeavePolicy $record): string => $record->ministry?->getTranslation('name', 'en') ?? 'All of government')
                    ->badge()
                    ->color(fn (LeavePolicy $record): string => $record->ministry_id ? 'warning' : 'gray'),
                TextColumn::make('leaveType.name')
                    ->formatStateUsing(fn ($record) => $record->leaveType?->getTranslation('name', 'en'))
                    ->sortable(),
                IconColumn::make('accrual_enabled')
                    ->label('Accrual')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('accrual_unit')
                    ->label('Given')
                    ->state(function (LeavePolicy $record): ?string {
                        if (! $record->accrual_enabled || ! $record->accrual_unit) {
                            return null;
                        }

                        $amount = (float) $record->accrual_rate.' '.Str::plural($record->accrual_unit->isHours() ? 'hour' : 'day', (float) $record->accrual_rate === 1.0 ? 1 : 2);

                        return $amount.($record->accrual_unit->isUpfront() ? ' at the start of each year' : ' each month');
                    })
                    ->placeholder('—'),
                TextColumn::make('annual_cap')
                    ->sortable()
                    ->placeholder('—'),
                IconColumn::make('carryover_enabled')
                    ->label('Carryover')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('final_approval')
                    ->label('Final approval')
                    ->state(fn (LeavePolicy $record): string => $record->requires_approval ? $record->finalApproverLabel() : 'No approval needed')
                    ->badge()
                    ->color(fn (LeavePolicy $record): string => $record->requires_approval ? 'info' : 'gray'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('ministry_id')
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('leave_type_id')
                    ->label('Leave Type')
                    ->relationship('leaveType', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeavePolicies::route('/'),
            'create' => Pages\CreateLeavePolicy::route('/create'),
            'edit' => Pages\EditLeavePolicy::route('/{record}/edit'),
        ];
    }
}
