<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Resources\MinistryResource\Pages;
use App\Models\Ministry;
use BackedEnum;
use Filament\Actions;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class MinistryResource extends Resource
{
    use HasTranslatableFields;

    protected static ?string $model = Ministry::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::BuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = 'Organization';

    protected static ?string $navigationLabel = 'Ministries';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                static::translatableTabs('name', 'Name', required: true),
                static::translatableTabs('address', 'Address'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->hierarchyOrder())
            ->columns([
                TextColumn::make('name')
                    ->formatStateUsing(fn (Ministry $record): string => $record->getTranslation('name', 'en'))
                    ->description(fn (Ministry $record): ?string => $record->is_governor_office ? 'Top of the government structure' : null)
                    ->searchable(),
                IconColumn::make('is_governor_office')
                    ->label('Governor\'s Office')
                    ->boolean()
                    ->trueIcon(Heroicon::Star)
                    ->falseIcon(null)
                    ->toggleable(),
                TextColumn::make('address')
                    ->formatStateUsing(fn (Ministry $record): ?string => $record->getTranslation('address', 'en'))
                    ->limit(50)
                    ->toggleable(),
                TextColumn::make('departments_count')
                    ->label('Departments')
                    ->counts('departments')
                    ->sortable(),
                TextColumn::make('employers_count')
                    ->label('Employees')
                    ->counts('employers')
                    ->sortable(),
                TextColumn::make('holidays_count')
                    ->label('Holidays')
                    ->counts('holidays')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_by')
                    ->label('Created By')
                    ->formatStateUsing(fn (Ministry $record): ?string => $record->createdBy?->name)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make()
                    ->visible(fn (Ministry $record): bool => $record->isDeletable()),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make()
                        ->using(fn (Collection $records) => $records->filter(fn (Ministry $ministry): bool => $ministry->isDeletable())->each->delete()),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMinistries::route('/'),
            'create' => Pages\CreateMinistry::route('/create'),
            'edit' => Pages\EditMinistry::route('/{record}/edit'),
        ];
    }

    protected static bool $isGloballySearchable = true;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'address'];
    }

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;
}
