<?php

namespace App\Filament\Resources;

use App\Enums\PayrollPeriodStatus;
use App\Filament\Resources\PayrollPeriodResource\Pages;
use App\Models\ExchangeRate;
use App\Models\Ministry;
use App\Models\PayrollPeriod;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class PayrollPeriodResource extends Resource
{
    protected static ?string $model = PayrollPeriod::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Calculator;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll & Compensation';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Period Details')
                    ->schema([
                        Select::make('ministry_id')
                            ->native(false)
                            ->label('Ministry')
                            ->relationship('ministry', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Ministry $record) => $record->getTranslation('name', 'en'))
                            ->required()
                            ->searchable()
                            ->preload()
                            ->helperText('The ministry (or the Governor\'s Office) this payroll period belongs to. Each runs its own payroll independently.'),
                        DatePicker::make('period_start')
                            ->native(false)
                            ->required()
                            ->helperText('The first day of the pay cycle (e.g. March 1).'),
                        DatePicker::make('period_end')
                            ->native(false)
                            ->required()
                            ->after('period_start')
                            ->helperText('The last day of the pay cycle (e.g. March 31). Must be after the start date.'),
                        Select::make('processing_currency_code')
                            ->native(false)
                            ->label('Processing Currency')
                            ->options(config('currency'))
                            ->default('USD')
                            ->required()
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function ($state, $set) {
                                if ($state && $state !== 'USD') {
                                    $latest = ExchangeRate::where('base_code', 'USD')
                                        ->where('quote_currency', $state)
                                        ->latest('rate_date')
                                        ->value('rate_date');
                                    $set('exchange_rate_date', $latest);
                                } else {
                                    $set('exchange_rate_date', null);
                                }
                            })

                            ->rules([
                                function () {
                                    return function (string $_attribute, $value, \Closure $fail) {
                                        if ($value && $value !== 'USD') {
                                            $exists = ExchangeRate::where('base_code', 'USD')
                                                ->where('quote_currency', $value)
                                                ->exists();
                                            if (! $exists) {
                                                $fail('No exchange rate found for '.$value.'. Add one in Exchange Rates first.');
                                            }
                                        }
                                    };
                                },
                            ])
                            ->helperText('All salary amounts will be converted and finalized in this currency for this period. If not USD, the latest exchange rate will be applied automatically.'),
                        DatePicker::make('exchange_rate_date')
                            ->native(false)
                            ->label('Exchange Rate Date')
                            ->disabled()
                            ->dehydrated()
                            ->hidden(fn ($get) => ! $get('processing_currency_code') || $get('processing_currency_code') === 'USD')
                            ->helperText('Automatically set to the most recent exchange rate available for the selected currency. Read-only.'),
                        Select::make('status')
                            ->native(false)
                            ->options(PayrollPeriodStatus::labels())
                            ->default('open')
                            ->required()
                            ->disabled()
                            ->dehydrated(fn ($record) => $record === null)
                            ->helperText('Always starts as Open. Advances automatically through workflow actions — cannot be changed manually.'),
                    ])
                    ->columns(2),

                Section::make('Locks & Approvals')
                    ->schema([
                        Toggle::make('immutable')
                            ->label('Immutable (Finalized)')
                            ->disabled(fn ($record) => $record?->immutable)
                            ->helperText('Once turned on, this payroll period is permanently locked and cannot be unlocked by anyone. Only enable this after the period is fully approved and paid.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('ministry.name')
                    ->formatStateUsing(fn ($record) => $record->ministry?->getTranslation('name', 'en'))
                    ->sortable(),
                TextColumn::make('period_start')
                    ->date()
                    ->sortable(),
                TextColumn::make('period_end')
                    ->date()
                    ->sortable(),
                TextColumn::make('processing_currency_code')
                    ->label('Currency')
                    ->badge()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    // The model casts status to the enum, so $state arrives as a case.
                    ->color(fn (PayrollPeriodStatus $state): string => $state->color())
                    ->formatStateUsing(fn (PayrollPeriodStatus $state): string => $state->label())
                    ->sortable(),
                IconColumn::make('immutable')
                    ->label('Finalized')
                    ->boolean(),
                TextColumn::make('approvedByUser.name')
                    ->label('Approved By')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('approved_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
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
                SelectFilter::make('status')
                    ->options(PayrollPeriodStatus::labels())
                    ->native(false)
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Actions\ViewAction::make(),
                Actions\EditAction::make()
                    ->hidden(fn ($record) => $record->immutable),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make()
                        ->action(function ($records) {
                            $blocked = $records->firstWhere('immutable', true);

                            if ($blocked) {
                                Notification::make()
                                    ->danger()
                                    ->title('Cannot delete finalized periods')
                                    ->body("Period \"{$blocked->name}\" is finalized. No periods were deleted.")
                                    ->send();

                                return;
                            }

                            DB::transaction(function () use ($records) {
                                $records->each->delete();
                            });
                        }),
                ]),
            ])
            ->defaultSort('period_start', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayrollPeriods::route('/'),
            'create' => Pages\CreatePayrollPeriod::route('/create'),
            'view' => Pages\ViewPayrollPeriod::route('/{record}'),
            'edit' => Pages\EditPayrollPeriod::route('/{record}/edit'),
        ];
    }
}
