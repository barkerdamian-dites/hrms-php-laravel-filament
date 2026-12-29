<?php

namespace App\Filament\Resources\EmployerResource\RelationManagers;

use App\Enums\CompensationReason;
use App\Enums\EmploymentActionType;
use App\Enums\PayBasis;
use App\Filament\Resources\EmployerResource;
use App\Filament\Resources\EmploymentActionResource;
use App\Filament\Resources\SalaryScaleResource;
use App\Models\EmployerCompensation;
use App\Models\SalaryStructure;
use App\Services\SalaryScaleService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use LogicException;

class CompensationsRelationManager extends RelationManager
{
    protected static string $relationship = 'compensations';

    protected static ?string $title = 'Compensation History';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Banknotes;

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('salary_structure_id')
                    ->native(false)
                    ->relationship('salaryStructure', 'name', fn ($query) => $query->where('is_active', true))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->helperText('The pay template to use. Only active structures are shown. The structure defines the deductions. Allowances are set on the position and under Pay on the employee.'),
                Select::make('currency_code')
                    ->native(false)
                    ->label('Currency')
                    ->options(config('currency'))
                    ->default('USD')
                    ->searchable()
                    ->required()
                    ->helperText('The currency this salary is paid in. Can differ from the payroll processing currency — the system will convert automatically.'),
                TextInput::make('basic_salary')
                    ->numeric()
                    ->minValue(0.01)
                    ->required()
                    ->helperText('The employee\'s base monthly salary. Percentage allowances and deductions are calculated from this number (e.g. a 10% housing allowance = 10% of this amount).'),
                DatePicker::make('effective_from')
                    ->native(false)
                    ->required()
                    ->helperText('The date this salary takes effect. Adding a new compensation automatically closes the previous one on this date.'),
                DatePicker::make('effective_to')
                    ->native(false)
                    ->after('effective_from')
                    ->helperText('Leave empty — this is set automatically when a newer compensation is added. Only fill it manually if you are entering historical records.'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('salaryStructure.name')
                    ->label('Structure')
                    ->sortable(),
                TextColumn::make('salary_grade')
                    ->label('Grade / step')
                    ->state(fn (EmployerCompensation $record): ?string => $record->salary_grade ? "{$record->salary_grade} / {$record->salary_step}" : null)
                    ->placeholder('Manual'),
                TextColumn::make('currency_code')
                    ->label('Currency')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('basic_salary')
                    ->money(fn ($record) => $record->currency_code)
                    ->sortable(),
                TextColumn::make('effective_from')
                    ->date()
                    ->sortable(),
                TextColumn::make('effective_to')
                    ->formatStateUsing(fn ($state) => $state ? Carbon::parse($state)->toFormattedDateString() : 'Current')
                    ->badge()
                    ->color(fn ($record) => $record->effective_to === null ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('change_reason')
                    ->label('Reason')
                    ->badge()
                    ->placeholder('—'),
            ])
            ->defaultSort('effective_from', 'desc')
            ->headerActions([
                ...array_map(
                    fn (EmploymentActionType $type): Actions\Action => EmploymentActionResource::requestAction($type),
                    EmploymentActionType::cases(),
                ),
                $this->setSalaryAction(),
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

    /** Put the employee on a grade and step, or give a contract worker a manual salary, from a chosen date. */
    private function setSalaryAction(): Actions\Action
    {
        return Actions\Action::make('setSalary')
            ->label('Set salary')
            ->color('gray')
            ->icon(Heroicon::PencilSquare)
            ->authorize(fn (): bool => auth()->user()->can('update', $this->getOwnerRecord()))
            ->modalWidth('2xl')
            ->fillForm(fn (): array => [
                'pay_basis' => $this->getOwnerRecord()->pay_basis ?? PayBasis::Contract,
                'salary_grade' => $this->getOwnerRecord()->salary_grade ?? $this->getOwnerRecord()->position?->default_salary_grade,
                'salary_step' => $this->getOwnerRecord()->salary_step ?? 1,
                'effective_from' => today(),
                'currency_code' => 'USD',
            ])
            ->schema([
                ToggleButtons::make('pay_basis')
                    ->label('Paid by')
                    ->options(PayBasis::class)
                    ->inline()
                    ->live()
                    ->required(),
                DatePicker::make('effective_from')
                    ->label('From')
                    ->native(false)
                    ->live()
                    ->required()
                    ->helperText('The current salary ends the day before.'),
                Grid::make(2)
                    ->visible(fn (Get $get): bool => EmployerResource::isOnScale($get('pay_basis')))
                    ->schema([
                        Select::make('salary_grade')
                            ->label('Grade')
                            ->native(false)
                            ->options(fn (): array => SalaryScaleResource::gradeOptions())
                            ->searchable()
                            ->live()
                            ->required(),
                        Select::make('salary_step')
                            ->label('Step')
                            ->native(false)
                            ->options(fn (): array => SalaryScaleResource::stepOptions())
                            ->live()
                            ->required(),
                        Text::make(fn (Get $get): string => SalaryScaleResource::amountLabel($get('salary_grade'), $get('salary_step'), $get('effective_from')))
                            ->columnSpanFull(),
                    ]),
                Grid::make(3)
                    ->visible(fn (Get $get): bool => ! EmployerResource::isOnScale($get('pay_basis')))
                    ->schema([
                        Select::make('salary_structure_id')
                            ->label('Pay template')
                            ->native(false)
                            ->options(fn (): array => SalaryStructure::where('is_active', true)->pluck('name', 'id')->all())
                            ->default(fn (): ?int => $this->getOwnerRecord()->compensations()->latest('effective_from')->value('salary_structure_id'))
                            ->required(),
                        Select::make('currency_code')
                            ->label('Currency')
                            ->native(false)
                            ->options(config('currency'))
                            ->searchable()
                            ->required(),
                        TextInput::make('basic_salary')
                            ->label('Monthly basic salary')
                            ->numeric()
                            ->minValue(0.01)
                            ->required(),
                    ]),
            ])
            ->action(function (array $data, Actions\Action $action): void {
                $employer = $this->getOwnerRecord();
                $from = Carbon::parse($data['effective_from']);

                if (EmployerResource::isOnScale($data['pay_basis'])) {
                    try {
                        app(SalaryScaleService::class)->place($employer, $data['salary_grade'], (int) $data['salary_step'], $from);
                    } catch (LogicException $exception) {
                        Notification::make()->danger()->title('Salary not set')->body($exception->getMessage())->send();
                        $action->halt();
                    }
                } else {
                    DB::transaction(function () use ($employer, $data, $from): void {
                        $employer->update(['pay_basis' => PayBasis::Contract, 'salary_grade' => null, 'salary_step' => null]);
                        $employer->compensations()->create([
                            'salary_structure_id' => $data['salary_structure_id'],
                            'currency_code' => $data['currency_code'],
                            'basic_salary' => $data['basic_salary'],
                            'effective_from' => $from->toDateString(),
                            'change_reason' => CompensationReason::Manual,
                        ]);
                    });
                }

                Notification::make()->success()->title('Salary set')->send();
            });
    }
}
