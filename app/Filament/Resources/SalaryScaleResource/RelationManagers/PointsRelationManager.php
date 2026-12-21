<?php

namespace App\Filament\Resources\SalaryScaleResource\RelationManagers;

use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PointsRelationManager extends RelationManager
{
    protected static string $relationship = 'points';

    protected static ?string $title = 'Edit amounts';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                TextInput::make('grade')
                    ->required()
                    ->maxLength(20),
                TextInput::make('step')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(50)
                    ->required(),
                TextInput::make('amount')
                    ->label('Monthly amount')
                    ->numeric()
                    ->minValue(0)
                    ->required(),
            ])
            ->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('grade')
                    ->searchable(),
                TextColumn::make('step'),
                TextInputColumn::make('amount')
                    ->label('Monthly amount')
                    ->type('number')
                    ->rules(['required', 'numeric', 'min:0'])
                    ->disabled(fn (): bool => ! auth()->user()->can('update', $this->getOwnerRecord())),
            ])
            ->defaultSort('id')
            ->paginated([27, 54, 'all'])
            ->defaultPaginationPageOption(27)
            ->filters([
                SelectFilter::make('grade')
                    ->options(fn (): array => array_combine($this->getOwnerRecord()->grades(), $this->getOwnerRecord()->grades()) ?: []),
            ])
            ->headerActions([
                Actions\CreateAction::make()->label('Add amount'),
            ])
            ->recordActions([
                Actions\DeleteAction::make(),
            ]);
    }
}
