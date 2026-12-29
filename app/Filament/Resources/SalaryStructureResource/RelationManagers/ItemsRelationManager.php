<?php

namespace App\Filament\Resources\SalaryStructureResource\RelationManagers;

use App\Enums\SalaryCalculationType;
use App\Enums\SalaryItemType;
use App\Filament\Concerns\HasTranslatableFields;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ItemsRelationManager extends RelationManager
{
    use HasTranslatableFields;

    protected static string $relationship = 'items';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                static::translatableTabs('name', 'Item Name', required: true),
                Select::make('type')
                    ->native(false)
                    ->options(SalaryItemType::labels())
                    ->required()
                    ->helperText('Deductions reduce the employee\'s pay (e.g. loan repayment, penalty). Earnings add to it (e.g. a bonus). Allowances such as housing do not go here: set them on the position, or under Pay on the employee.'),
                Select::make('calculation_type')
                    ->native(false)
                    ->options(SalaryCalculationType::labels())
                    ->required()
                    ->live()
                    ->helperText('Fixed: same amount every month. Percentage: calculated as a % of the employee\'s basic salary.'),
                TextInput::make('value')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->maxValue(fn ($get) => $get('calculation_type') === SalaryCalculationType::Percentage->value ? 100 : PHP_INT_MAX)
                    ->helperText(fn ($get) => match ($get('calculation_type')) {
                        SalaryCalculationType::Fixed->value => 'Enter the flat amount paid every month in the structure\'s currency (e.g. 200 means $200/month).',
                        SalaryCalculationType::Percentage->value => 'Enter the percentage of the basic salary (e.g. 10 means 10% of basic).',
                        default => 'Select a calculation type first.',
                    }),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->formatStateUsing(fn ($record) => $record->getTranslation('name', 'en'))
                    ->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->color(fn ($state): string => ($state instanceof SalaryItemType ? $state : SalaryItemType::tryFrom($state))?->color() ?? 'gray')
                    ->sortable(),
                TextColumn::make('calculation_type')
                    ->badge()
                    ->sortable(),
                TextColumn::make('value')
                    ->numeric()
                    ->sortable(),
            ])
            ->headerActions([
                Actions\CreateAction::make(),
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
}
