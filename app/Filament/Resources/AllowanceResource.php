<?php

namespace App\Filament\Resources;

use App\Enums\AllowanceIcon;
use App\Enums\SalaryCalculationType;
use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Resources\AllowanceResource\Pages;
use App\Models\Allowance;
use App\Services\AllowanceService;
use BackedEnum;
use Closure;
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use UnitEnum;

class AllowanceResource extends Resource
{
    use HasTranslatableFields;

    protected static ?string $model = Allowance::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Gift;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll & Compensation';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->schema(static::fields());
    }

    /** @return array<int, mixed> */
    public static function fields(): array
    {
        return [
            static::translatableTabs('name', 'Name', required: true),
            ToggleButtons::make('icon')
                ->options(AllowanceIcon::class)
                ->default(AllowanceIcon::Other)
                ->inline()
                ->required(),
            ...static::amountFields('Usual amount'),
        ];
    }

    /**
     * Percentage or fixed, the amount, and what it comes to for a given salary.
     *
     * @param  Closure|null  $salary  Returns array{basic: float, currency: string}|null for the live preview.
     * @return array<int, mixed>
     */
    public static function amountFields(string $label = 'Amount', ?Closure $salary = null): array
    {
        $isPercentage = fn (Get $get): bool => static::calculationType($get('calculation_type')) === SalaryCalculationType::Percentage;

        return [
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                ToggleButtons::make('calculation_type')
                    ->label('Paid as')
                    ->options([
                        SalaryCalculationType::Percentage->value => '% of salary',
                        SalaryCalculationType::Fixed->value => 'Fixed amount',
                    ])
                    ->icons([
                        SalaryCalculationType::Percentage->value => Heroicon::ReceiptPercent,
                        SalaryCalculationType::Fixed->value => Heroicon::Banknotes,
                    ])
                    ->default(SalaryCalculationType::Percentage->value)
                    ->inline()
                    ->live()
                    ->required(),
                TextInput::make('value')
                    ->label($label)
                    ->numeric()
                    ->required()
                    ->minValue(0.01)
                    ->maxValue(fn (Get $get): int => $isPercentage($get) ? 100 : 99999999)
                    ->suffix(fn (Get $get): string => $isPercentage($get) ? '% of basic salary' : 'a month')
                    ->live(debounce: 400)
                    ->helperText(fn (Get $get): ?string => $isPercentage($get) ? null : 'In the currency the employee is paid in.'),
            ]),
            Text::make(function (Get $get) use ($salary): string {
                $pay = $salary ? app()->call($salary) : null;
                $type = static::calculationType($get('calculation_type'));

                if (! $pay || ! $type || ! is_numeric($get('value'))) {
                    return '';
                }

                return 'Comes to '.static::money(app(AllowanceService::class)->amount($type, (float) $get('value'), $pay['basic']), $pay['currency']).' a month.';
            })
                ->visible($salary !== null)
                ->weight('semibold'),
        ];
    }

    public static function calculationType(mixed $state): ?SalaryCalculationType
    {
        return $state instanceof SalaryCalculationType ? $state : SalaryCalculationType::tryFrom((string) $state);
    }

    public static function describe(SalaryCalculationType $type, float $value): string
    {
        return $type === SalaryCalculationType::Percentage
            ? Number::format($value, maxPrecision: 2).'% of salary'
            : Number::format($value, precision: 2).' a month';
    }

    public static function money(float $amount, string $currency): string
    {
        return $currency.' '.Number::format($amount, precision: 2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                IconColumn::make('icon')
                    ->label('')
                    ->width('1%')
                    ->icon(fn (AllowanceIcon $state): string => $state->getIcon())
                    ->color('gray'),
                TextColumn::make('name')
                    ->formatStateUsing(fn (Allowance $record): string => $record->getTranslation('name', 'en'))
                    ->weight('medium')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('value')
                    ->label('Usual amount')
                    ->formatStateUsing(fn (Allowance $record): string => static::describe($record->calculation_type, $record->value)),
                TextColumn::make('position_allowances_count')
                    ->label('Positions')
                    ->counts('positionAllowances')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('employer_allowances_count')
                    ->label('Employee exceptions')
                    ->counts('employerAllowances')
                    ->badge()
                    ->color('gray'),
            ])
            ->defaultSort('id')
            ->recordActions([
                Actions\EditAction::make()
                    ->modalDescription('The usual amount is only a starting point: changing it here does not change what positions or employees already get.'),
                Actions\DeleteAction::make()
                    ->disabled(fn (Allowance $record): bool => $record->isInUse())
                    ->tooltip(fn (Allowance $record): ?string => $record->isInUse() ? 'In use: remove it from positions and employees first.' : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAllowances::route('/'),
        ];
    }
}
