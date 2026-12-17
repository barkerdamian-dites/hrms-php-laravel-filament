<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Resources\DepartmentResource\Pages;
use App\Models\Department;
use App\Models\Ministry;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class DepartmentResource extends Resource
{
    use HasTranslatableFields;

    protected static ?string $model = Department::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::RectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Organization';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('ministry_id')
                    ->label('Ministry / Office')
                    ->native(false)
                    ->relationship('ministry', 'name', fn (Builder $query): Builder => $query->hierarchyOrder())
                    ->getOptionLabelFromRecordUsing(fn (Ministry $record): string => $record->getTranslation('name', 'en'))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->helperText('Moving a department to another ministry also moves its employees.'),
                static::translatableTabs('name', 'Department Name', required: true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->formatStateUsing(fn (Department $record): string => $record->getTranslation('name', 'en'))
                    ->searchable(),
                TextColumn::make('ministry.name')
                    ->label('Ministry / Office')
                    ->formatStateUsing(fn (Department $record): ?string => $record->ministry?->getTranslation('name', 'en'))
                    ->badge()
                    ->color(fn (Department $record): string => $record->ministry?->is_governor_office ? 'warning' : 'gray')
                    ->sortable(),
                TextColumn::make('employers_count')
                    ->label('Employees')
                    ->counts('employers')
                    ->sortable(),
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
                    ->formatStateUsing(fn (Department $record): ?string => $record->createdBy?->name)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('ministry_id')
                    ->label('Ministry / Office')
                    ->relationship('ministry', 'name', fn (Builder $query): Builder => $query->hierarchyOrder())
                    ->getOptionLabelFromRecordUsing(fn (Ministry $record): string => $record->getTranslation('name', 'en'))
                    ->native(false)
                    ->preload(),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make()
                    ->visible(fn (Department $record): bool => ! $record->employers()->exists()),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('ministry_id');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDepartments::route('/'),
            'create' => Pages\CreateDepartment::route('/create'),
            'edit' => Pages\EditDepartment::route('/{record}/edit'),
        ];
    }

    protected static bool $isGloballySearchable = true;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;
}
