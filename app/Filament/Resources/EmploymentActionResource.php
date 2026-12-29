<?php

namespace App\Filament\Resources;

use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Enums\PayBasis;
use App\Filament\Resources\EmploymentActionResource\Pages;
use App\Filament\Resources\EmploymentActionResource\RelationManagers\ApprovalsRelationManager;
use App\Models\ApprovalWorkflow;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\Ministry;
use App\Models\Position;
use App\Models\SalaryScale;
use App\Models\SalaryStructure;
use App\Services\EmploymentActionService;
use App\Settings\AllowanceSettings;
use BackedEnum;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use LogicException;
use UnitEnum;

class EmploymentActionResource extends Resource
{
    protected static ?string $model = EmploymentAction::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::ArrowsUpDown;

    protected static string|UnitEnum|null $navigationGroup = 'Employees';

    protected static ?string $navigationLabel = 'Employment Actions';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::where('status', EmploymentActionStatus::Pending)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Action')
                    ->icon(Heroicon::ArrowsUpDown)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('type')->badge(),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('reference_no')->label('Decree / reference no.')->placeholder('—'),
                        TextEntry::make('employer.full_name')
                            ->label('Employee')
                            ->formatStateUsing(fn (EmploymentAction $record): string => $record->employer->getTranslation('full_name', 'en'))
                            ->url(fn (EmploymentAction $record): string => EmployerResource::getUrl('edit', ['record' => $record->employer_id])),
                        TextEntry::make('effective_from')->label(fn (EmploymentAction $record): string => $record->type === EmploymentActionType::Termination ? 'Last working day' : 'Start date')->date(),
                        TextEntry::make('effective_to')->label('End date')->date()->placeholder(fn (EmploymentAction $record): string => $record->type->isTemporary() ? 'Open-ended' : '—'),
                        TextEntry::make('reason')->columnSpanFull()->placeholder('—'),
                    ]),
                Section::make('Change')
                    ->icon(Heroicon::ArrowRight)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('toMinistry.name')->label('New ministry / office')
                            ->formatStateUsing(fn (EmploymentAction $record): ?string => $record->toMinistry?->displayName())
                            ->visible(fn (EmploymentAction $record): bool => $record->to_ministry_id !== null),
                        TextEntry::make('toDepartment.name')->label('New department')
                            ->formatStateUsing(fn (EmploymentAction $record): ?string => $record->toDepartment?->displayName())
                            ->visible(fn (EmploymentAction $record): bool => $record->to_department_id !== null || $record->to_ministry_id !== null)
                            ->placeholder('None: directly under the ministry'),
                        TextEntry::make('toUnit.name')->label('New unit')
                            ->formatStateUsing(fn (EmploymentAction $record): ?string => $record->toUnit?->displayName())
                            ->visible(fn (EmploymentAction $record): bool => $record->to_unit_id !== null),
                        TextEntry::make('toPosition.name')->label(fn (EmploymentAction $record): string => $record->type === EmploymentActionType::Acting ? 'Acting as' : 'New position')
                            ->formatStateUsing(fn (EmploymentAction $record): ?string => $record->toPosition?->getTranslation('name', 'en'))
                            ->visible(fn (EmploymentAction $record): bool => $record->to_position_id !== null),
                        TextEntry::make('actingFor.full_name')->label('Acting for')
                            ->formatStateUsing(fn (EmploymentAction $record): ?string => $record->actingFor?->getTranslation('full_name', 'en'))
                            ->helperText('Can also decide approvals sent to this person while the acting appointment is in effect.')
                            ->visible(fn (EmploymentAction $record): bool => $record->acting_for_employer_id !== null),
                        TextEntry::make('salary_grade')->label('Grade / step')
                            ->formatStateUsing(fn (EmploymentAction $record): string => "Grade {$record->salary_grade}, step {$record->salary_step}")
                            ->visible(fn (EmploymentAction $record): bool => $record->salary_grade !== null),
                        TextEntry::make('basic_salary')->label('New basic salary')
                            ->money(fn (EmploymentAction $record): string => $record->currency_code ?? 'USD')
                            ->visible(fn (EmploymentAction $record): bool => $record->basic_salary !== null),
                        TextEntry::make('salaryStructure.name')->label('Salary structure')
                            ->visible(fn (EmploymentAction $record): bool => $record->salary_structure_id !== null),
                        TextEntry::make('pay_percentage')->label('Pay during suspension')->suffix('%')
                            ->visible(fn (EmploymentAction $record): bool => $record->type === EmploymentActionType::Suspension),
                        TextEntry::make('fromPosition.name')->label('Position before')
                            ->formatStateUsing(fn (EmploymentAction $record): ?string => $record->fromPosition?->getTranslation('name', 'en'))
                            ->visible(fn (EmploymentAction $record): bool => $record->applied_at !== null),
                        TextEntry::make('applied_at')->label('Applied')->dateTime()->placeholder('Not yet'),
                        TextEntry::make('reverted_at')->label('Ended / restored')->dateTime()
                            ->visible(fn (EmploymentAction $record): bool => $record->type->isTemporary()),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['employer', 'approvals.role', 'approvals.user', 'approvals.manager']))
            ->columns([
                TextColumn::make('type')->badge()->sortable(),
                TextColumn::make('employer.full_name')
                    ->label('Employee')
                    ->formatStateUsing(fn (EmploymentAction $record): string => $record->employer->getTranslation('full_name', 'en'))
                    ->searchable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('current_step')
                    ->label('Waiting on')
                    ->state(fn (EmploymentAction $record): ?string => $record->currentApproval()?->approverLabel())
                    ->placeholder('—'),
                TextColumn::make('effective_from')->label('Start')->date()->sortable(),
                TextColumn::make('effective_to')->label('End')->date()->sortable()->placeholder('—'),
                TextColumn::make('reference_no')->label('Reference')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Requested')->dateTime()->sortable()->toggleable(),
                TextColumn::make('createdBy.name')->label('Requested by')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->options(EmploymentActionType::labels())->multiple()->native(false),
                SelectFilter::make('status')->options(EmploymentActionStatus::labels())->multiple()->native(false),
            ])
            ->recordActions([
                static::approveAction(),
                static::rejectAction(),
                Actions\ViewAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            ApprovalsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmploymentActions::route('/'),
            'view' => Pages\ViewEmploymentAction::route('/{record}'),
        ];
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record?->summary();
    }

    /** A menu with one request dialog per action type, for an employee page. */
    public static function requestActionGroup(): ActionGroup
    {
        return ActionGroup::make(array_map(
            fn (EmploymentActionType $type): Action => static::requestAction($type),
            EmploymentActionType::cases(),
        ))
            ->label('Employment action')
            ->icon(Heroicon::ArrowsUpDown)
            ->button()
            ->color('gray');
    }

    /**
     * The request dialog for one action type. On an employee page the employee is the page's record;
     * elsewhere the dialog asks for the employee first.
     */
    public static function requestAction(EmploymentActionType $type, bool $choosesEmployee = false): Action
    {
        return Action::make("request_{$type->value}")
            ->label($type->label())
            ->icon($type->getIcon())
            ->color($type->color())
            ->modalHeading(fn ($livewire): string => $type->label().($choosesEmployee ? '' : ' — '.static::ownerEmployee($livewire)?->getTranslation('full_name', 'en')))
            ->modalDescription($type->description())
            ->modalSubmitActionLabel('Submit for approval')
            ->modalWidth('3xl')
            ->authorize(fn (): bool => auth()->user()?->can('create', EmploymentAction::class) ?? false)
            ->visible(fn ($livewire): bool => $choosesEmployee || static::ownerEmployee($livewire)?->employmentStatus?->code !== 'terminated')
            ->fillForm(fn ($livewire): array => $choosesEmployee ? [] : static::defaultsFor($type, static::ownerEmployee($livewire)))
            ->schema(fn ($livewire): array => static::requestSchema($type, $choosesEmployee, $choosesEmployee ? null : static::ownerEmployee($livewire)))
            ->action(function (array $data, $livewire, Action $action) use ($type, $choosesEmployee): void {
                $employer = $choosesEmployee ? Employer::findOrFail($data['employer_id']) : static::ownerEmployee($livewire);

                if (filled($data['salary_grade'] ?? null) && filled($data['salary_step'] ?? null)) {
                    $scale = SalaryScale::inForceOn(Carbon::parse($data['effective_from']));
                    $amount = $scale?->monthlyAmountFor($data['salary_grade'], (int) $data['salary_step']);

                    if ($amount === null) {
                        Notification::make()->title('Could not submit')->body(SalaryScaleResource::amountLabel($data['salary_grade'], $data['salary_step'], $data['effective_from']))->danger()->send();
                        $action->halt();

                        return;
                    }

                    $data = [...$data, 'basic_salary' => $amount, 'currency_code' => $scale->currency_code, 'salary_structure_id' => $scale->salary_structure_id];
                } else {
                    $data = [...$data, 'salary_grade' => null, 'salary_step' => null];
                }

                try {
                    $record = app(EmploymentActionService::class)->submit($employer, $type, $data);
                } catch (LogicException $exception) {
                    Notification::make()->title('Could not submit')->body($exception->getMessage())->danger()->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title("{$type->label()} submitted")
                    ->body(match ($record->status) {
                        EmploymentActionStatus::Pending => 'Waiting on: '.$record->currentApproval()?->approverLabel(),
                        default => 'All steps approved. Status: '.$record->status->label(),
                    })
                    ->success()
                    ->actions([Action::make('open')->label('Open')->url(static::getUrl('view', ['record' => $record]))])
                    ->send();
            });
    }

    /**
     * @return array<int, mixed>
     */
    private static function requestSchema(EmploymentActionType $type, bool $choosesEmployee, ?Employer $employer): array
    {
        $isTermination = $type === EmploymentActionType::Termination;

        return [
            Select::make('employer_id')
                ->label('Employee')
                ->visible($choosesEmployee)
                ->required($choosesEmployee)
                ->native(false)
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => Employer::query()
                    ->where('full_name->en', 'like', "%{$search}%")
                    ->limit(50)->get()
                    ->mapWithKeys(fn (Employer $employee): array => [$employee->id => $employee->getTranslation('full_name', 'en')])->all())
                ->getOptionLabelUsing(fn ($value): ?string => Employer::find($value)?->getTranslation('full_name', 'en'))
                ->live()
                ->afterStateUpdated(function (?string $state, Set $set) use ($type): void {
                    foreach (static::defaultsFor($type, $state ? Employer::find($state) : null) as $field => $value) {
                        $set($field, $value);
                    }
                }),

            Callout::make(fn (Get $get): string => static::chainSummary($type, static::employeeFor($employer, $get)))
                ->icon(Heroicon::ShieldCheck)
                ->color(fn (Get $get): string => static::workflowFor($type, static::employeeFor($employer, $get)) ? 'info' : 'danger')
                ->description(fn (Get $get): HtmlString => new HtmlString(static::currentAssignment(static::employeeFor($employer, $get)))),

            Grid::make(3)->schema([
                TextInput::make('reference_no')
                    ->label('Decree / reference no.')
                    ->maxLength(255),
                DatePicker::make('effective_from')
                    ->label(match ($type) {
                        EmploymentActionType::Termination => 'Last working day',
                        EmploymentActionType::Transfer, EmploymentActionType::Promotion, EmploymentActionType::Demotion => 'Effective date',
                        default => 'Start date',
                    })
                    ->native(false)
                    ->required()
                    ->default(today()),
                DatePicker::make('effective_to')
                    ->label('End date')
                    ->native(false)
                    ->visible($type->isTemporary())
                    ->required($type->requiresEndDate())
                    ->afterOrEqual('effective_from')
                    ->helperText($type === EmploymentActionType::Suspension ? 'Leave empty for an open-ended suspension; it can be lifted later.' : 'Position and pay are restored the day after.'),
            ]),

            Section::make($type === EmploymentActionType::Transfer ? 'Transfer to' : 'Position')
                ->visible($type->changesPosition())
                ->compact()
                ->columns(3)
                ->schema([
                    Select::make('to_ministry_id')
                        ->label('Ministry / office')
                        ->visible($type === EmploymentActionType::Transfer)
                        ->required($type === EmploymentActionType::Transfer)
                        ->native(false)
                        ->options(fn (): array => Ministry::query()->hierarchyOrder()->get()->mapWithKeys(fn (Ministry $ministry): array => [$ministry->id => $ministry->displayName()])->all())
                        ->live()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('to_department_id', null);
                            $set('to_unit_id', null);
                        }),
                    Select::make('to_department_id')
                        ->label('Department')
                        ->visible($type === EmploymentActionType::Transfer)
                        ->native(false)
                        ->placeholder('None: directly under the ministry')
                        ->helperText('Leave empty for posts that sit directly under the ministry or the Governor\'s Office, e.g. a Permanent Secretary or Minister.')
                        ->options(fn (Get $get): array => Department::where('ministry_id', $get('to_ministry_id'))->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->displayName()])->all())
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('to_unit_id', null)),
                    ...($type === EmploymentActionType::Transfer ? [UnitResource::select('to_unit_id', 'to_department_id')->helperText('Leave empty to work for the whole department.')] : []),
                    Select::make('to_position_id')
                        ->label($type === EmploymentActionType::Acting ? 'Acting as' : 'New position')
                        ->required(in_array($type, [EmploymentActionType::Acting, EmploymentActionType::Promotion, EmploymentActionType::Demotion], true))
                        ->helperText($type === EmploymentActionType::Transfer ? 'Leave empty to keep the current position.' : null)
                        ->native(false)
                        ->searchable()
                        ->options(fn (): array => Position::all()->mapWithKeys(fn (Position $position): array => [$position->id => $position->getTranslation('name', 'en')])->all())
                        ->live()
                        ->afterStateUpdated(function ($state, Get $get, Set $set) use ($type, $employer): void {
                            $position = Position::find($state);
                            $grade = $position?->default_salary_grade;

                            if ($grade && $type->allowsNewSalary()) {
                                $set('salary_grade', $grade);
                                $set('salary_step', 1);
                            }

                            if ($position?->salary_structure_id && $type->allowsNewSalary()) {
                                $set('salary_structure_id', $position->salary_structure_id);
                            }

                            if ($type === EmploymentActionType::Acting) {
                                $set('acting_for_employer_id', static::positionHolderFor(static::employeeFor($employer, $get), $position));
                            }
                        }),
                    Select::make('acting_for_employer_id')
                        ->label('Acting for')
                        ->visible($type === EmploymentActionType::Acting)
                        ->native(false)
                        ->searchable()
                        ->options(fn (Get $get): array => Employer::query()
                            ->whereKeyNot(static::employeeFor($employer, $get)?->id)
                            ->whereDoesntHave('employmentStatus', fn (Builder $query) => $query->where('code', 'terminated'))
                            ->with('position')
                            ->get()
                            ->mapWithKeys(fn (Employer $holder): array => [$holder->id => $holder->getTranslation('full_name', 'en').($holder->position ? ' — '.$holder->position->getTranslation('name', 'en') : '')])
                            ->all())
                        ->columnSpan(2)
                        ->helperText('Filled in with the position\'s current holder. Approvals that go to them can also be decided by the acting employee, and the acting employee sees their team\'s approvals.'),
                ]),

            Section::make('New salary')
                ->description(fn (Get $get): string => match (true) {
                    $type === EmploymentActionType::Acting => 'Paid for the acting period only; the previous salary resumes the day after the end date. Allowances while acting: '.Str::lcfirst(app(AllowanceSettings::class)->acting_rule->getLabel()).'.',
                    $type === EmploymentActionType::Transfer => 'Optional. Leave the salary empty to keep the current pay.',
                    default => 'Takes effect on the effective date and replaces the current salary.',
                })
                ->visible($type->allowsNewSalary())
                ->compact()
                ->columns(3)
                ->schema([
                    ToggleButtons::make('salary_basis')
                        ->hiddenLabel()
                        ->options([PayBasis::Scale->value => 'Grade and step', PayBasis::Contract->value => 'Enter amount'])
                        ->inline()
                        ->live()
                        ->columnSpanFull(),
                    Select::make('salary_grade')
                        ->label('Grade')
                        ->visible(fn (Get $get): bool => $get('salary_basis') === PayBasis::Scale->value)
                        ->native(false)
                        ->options(fn (): array => SalaryScaleResource::gradeOptions())
                        ->searchable()
                        ->live()
                        ->requiredWith('salary_step')
                        ->required($type->requiresNewSalary()),
                    Select::make('salary_step')
                        ->label('Step')
                        ->visible(fn (Get $get): bool => $get('salary_basis') === PayBasis::Scale->value)
                        ->native(false)
                        ->options(fn (): array => SalaryScaleResource::stepOptions())
                        ->live()
                        ->requiredWith('salary_grade')
                        ->required($type->requiresNewSalary()),
                    Text::make(fn (Get $get): string => SalaryScaleResource::amountLabel($get('salary_grade'), $get('salary_step'), $get('effective_from')))
                        ->visible(fn (Get $get): bool => $get('salary_basis') === PayBasis::Scale->value)
                        ->columnSpanFull(),
                    Select::make('salary_structure_id')
                        ->label('Salary structure')
                        ->visible(fn (Get $get): bool => $get('salary_basis') !== PayBasis::Scale->value)
                        ->native(false)
                        ->options(fn (): array => SalaryStructure::where('is_active', true)->pluck('name', 'id')->all())
                        ->requiredWith('basic_salary')
                        ->required($type->requiresNewSalary()),
                    Select::make('currency_code')
                        ->label('Currency')
                        ->visible(fn (Get $get): bool => $get('salary_basis') !== PayBasis::Scale->value)
                        ->native(false)
                        ->options(config('currency'))
                        ->searchable()
                        ->requiredWith('basic_salary')
                        ->required($type->requiresNewSalary()),
                    TextInput::make('basic_salary')
                        ->label('Basic salary')
                        ->visible(fn (Get $get): bool => $get('salary_basis') !== PayBasis::Scale->value)
                        ->numeric()
                        ->minValue(0.01)
                        ->required($type->requiresNewSalary()),
                ]),

            TextInput::make('pay_percentage')
                ->label('Pay during suspension')
                ->visible($type === EmploymentActionType::Suspension)
                ->required($type === EmploymentActionType::Suspension)
                ->numeric()
                ->integer()
                ->minValue(0)
                ->maxValue(100)
                ->suffix('%')
                ->default(50)
                ->helperText('100 = full pay, 50 = half pay, 0 = unpaid. Applied to the basic salary for the suspension period.'),

            Textarea::make('reason')
                ->label($isTermination ? 'Grounds for termination' : 'Reason / justification')
                ->rows(3)
                ->required(in_array($type, [EmploymentActionType::Demotion, EmploymentActionType::Suspension, EmploymentActionType::Termination], true))
                ->maxLength(5000),
        ];
    }

    /**
     * Form defaults taken from the employee's current assignment and pay.
     *
     * @return array<string, mixed>
     */
    private static function defaultsFor(EmploymentActionType $type, ?Employer $employer): array
    {
        $compensation = $employer?->compensations()->latest('effective_from')->first();

        return array_filter([
            'effective_from' => today()->toDateString(),
            'to_ministry_id' => $type === EmploymentActionType::Transfer ? $employer?->ministry_id : null,
            'salary_structure_id' => $type->allowsNewSalary() ? $compensation?->salary_structure_id : null,
            'currency_code' => $type->allowsNewSalary() ? ($compensation?->currency_code ?? 'USD') : null,
            'pay_percentage' => $type === EmploymentActionType::Suspension ? 50 : null,
            'salary_basis' => $type->allowsNewSalary()
                ? ($employer?->pay_basis === PayBasis::Scale || (! $employer && SalaryScale::exists()) ? PayBasis::Scale->value : PayBasis::Contract->value)
                : null,
            'salary_grade' => $type->allowsNewSalary() && $type !== EmploymentActionType::Transfer ? $employer?->salary_grade : null,
            'salary_step' => $type->allowsNewSalary() && $type !== EmploymentActionType::Transfer ? $employer?->salary_step : null,
        ], fn ($value): bool => $value !== null);
    }

    /**
     * Who holds the position in their own right, preferring the same unit, then the same department, then the same ministry.
     * Null when nobody, or nobody clearly, holds it.
     */
    public static function positionHolderFor(?Employer $employee, ?Position $position): ?int
    {
        if (! $position) {
            return null;
        }

        $holders = Employer::query()
            ->where('position_id', $position->id)
            ->when($employee, fn (Builder $query) => $query->whereKeyNot($employee->id))
            ->whereDoesntHave('employmentStatus', fn (Builder $query) => $query->where('code', 'terminated'))
            ->whereDoesntHave('activeActing', fn (Builder $query) => $query->where('to_position_id', $position->id))
            ->get();

        foreach (array_filter([$employee?->unit_id ? 'unit_id' : null, 'department_id', 'ministry_id']) as $place) {
            $nearby = $employee ? $holders->where($place, $employee->{$place}) : collect();

            if ($nearby->count() === 1) {
                return $nearby->first()->id;
            }
        }

        return $holders->count() === 1 ? $holders->first()->id : null;
    }

    private static function ownerEmployee(mixed $livewire): ?Employer
    {
        return method_exists($livewire, 'getOwnerRecord') ? $livewire->getOwnerRecord() : null;
    }

    private static function employeeFor(?Employer $employer, Get $get): ?Employer
    {
        return $employer ?? ($get('employer_id') ? Employer::find($get('employer_id')) : null);
    }

    private static function workflowFor(EmploymentActionType $type, ?Employer $employer): ?ApprovalWorkflow
    {
        return ApprovalWorkflow::resolveFor($type, $employer?->ministry_id);
    }

    private static function chainSummary(EmploymentActionType $type, ?Employer $employer): string
    {
        $workflow = static::workflowFor($type, $employer);

        if (! $workflow || $workflow->steps->isEmpty()) {
            return "No approval workflow is set up for {$type->label()}. Add one under Settings → Approval Workflows before submitting.";
        }

        return 'Approval chain: '.$workflow->steps->pluck('name')->implode(' → ');
    }

    private static function currentAssignment(?Employer $employer): string
    {
        if (! $employer) {
            return 'Choose an employee to see their current assignment.';
        }

        $compensation = $employer->compensations()->latest('effective_from')->first();

        return collect([
            'Currently: '.e($employer->position?->getTranslation('name', 'en') ?? 'No position'),
            e($employer->department?->displayName() ?? 'No department'),
            e($employer->ministry?->displayName() ?? 'No ministry'),
            $employer->pay_basis === PayBasis::Scale && $employer->salary_grade ? 'Grade '.e($employer->salary_grade).', step '.e((string) $employer->salary_step) : 'Not on the salary scale',
            $compensation ? 'Basic salary '.e(Number::currency((float) $compensation->basic_salary, $compensation->currency_code)) : 'No salary on record',
        ])->implode(' · ');
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->icon(Heroicon::CheckCircle)
            ->color('success')
            ->visible(fn (EmploymentAction $record): bool => static::canDecideNow($record))
            ->modalHeading(fn (EmploymentAction $record): string => 'Approve: '.$record->currentApproval()?->name)
            ->modalDescription(fn (EmploymentAction $record): string => $record->summary())
            ->schema([Textarea::make('comment')->rows(2)])
            ->action(function (EmploymentAction $record, array $data): void {
                app(EmploymentActionService::class)->approve($record->currentApproval(), auth()->user(), $data['comment'] ?? null);
                $record->refresh();

                Notification::make()->title('Approved')
                    ->body($record->status === EmploymentActionStatus::Pending ? 'Now waiting on: '.$record->currentApproval()?->approverLabel() : 'Status: '.$record->status->label())
                    ->success()->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->icon(Heroicon::XCircle)
            ->color('danger')
            ->visible(fn (EmploymentAction $record): bool => static::canDecideNow($record))
            ->modalHeading(fn (EmploymentAction $record): string => 'Reject: '.$record->summary())
            ->schema([Textarea::make('comment')->label('Reason for rejection')->required()->rows(3)])
            ->action(function (EmploymentAction $record, array $data): void {
                app(EmploymentActionService::class)->reject($record->currentApproval(), auth()->user(), $data['comment']);

                Notification::make()->title('Rejected')->success()->send();
            });
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancel action')
            ->icon(Heroicon::NoSymbol)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('The action will not take effect. This cannot be undone.')
            ->visible(fn (EmploymentAction $record): bool => in_array($record->status, [EmploymentActionStatus::Pending, EmploymentActionStatus::Scheduled], true))
            ->authorize(fn (EmploymentAction $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->action(function (EmploymentAction $record): void {
                app(EmploymentActionService::class)->cancel($record);

                Notification::make()->title('Action cancelled')->success()->send();
            });
    }

    public static function endEarlyAction(): Action
    {
        return Action::make('endEarly')
            ->label(fn (EmploymentAction $record): string => $record->type === EmploymentActionType::Suspension ? 'Lift suspension' : 'End acting early')
            ->icon(Heroicon::Stop)
            ->color('warning')
            ->visible(fn (EmploymentAction $record): bool => $record->status === EmploymentActionStatus::InEffect)
            ->authorize(fn (EmploymentAction $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->modalDescription('Status, position and pay are restored from the day after the last day.')
            ->schema([
                DatePicker::make('last_day')
                    ->label('Last day')
                    ->native(false)
                    ->required()
                    ->default(today()->subDay())
                    ->minDate(fn (EmploymentAction $record) => $record->effective_from),
            ])
            ->action(function (EmploymentAction $record, array $data, Action $action): void {
                try {
                    app(EmploymentActionService::class)->endEarly($record, Carbon::parse($data['last_day']));
                } catch (LogicException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Updated')->body('Restored from '.Carbon::parse($data['last_day'])->addDay()->toFormattedDateString().'.')->success()->send();
            });
    }

    private static function canDecideNow(EmploymentAction $record): bool
    {
        $approval = $record->currentApproval();

        return $approval !== null
            && auth()->user() !== null
            && app(EmploymentActionService::class)->canDecide($approval, auth()->user());
    }
}
