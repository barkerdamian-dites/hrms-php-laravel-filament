<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Resources\PositionResource\Pages;
use App\Models\Position;
use BackedEnum;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use UnitEnum;

class PositionResource extends Resource
{
    use HasTranslatableFields;

    protected static ?string $model = Position::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Briefcase;

    protected static string|UnitEnum|null $navigationGroup = 'Organization';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->schema(static::fields());
    }

    /**
     * @return array<int, mixed> The position fields; without system access when creating a position from another form.
     */
    public static function fields(bool $withAccess = true): array
    {
        return array_values(array_filter([
            static::translatableTabs('name', 'Position Name', required: true),
            Select::make('default_salary_grade')
                ->label('Default salary grade')
                ->native(false)
                ->options(fn (): array => SalaryScaleResource::gradeOptions())
                ->searchable()
                ->helperText('Filled in automatically when someone is given this position, e.g. every Director on the same grade. It can still be changed for each employee.'),
            Select::make('salary_structure_id')
                ->label('Pay template')
                ->relationship('salaryStructure', 'name', fn (Builder $query) => $query->where('is_active', true))
                ->native(false)
                ->preload()
                ->helperText('Allowances and deductions for this position. Used for anyone appointed to it, including while acting in it.'),
            Select::make('roles')
                ->label('System access')
                ->relationship('roles', 'name', fn (Builder $query) => $query->where('name', '!=', Utils::getSuperAdminName()))
                ->getOptionLabelFromRecordUsing(fn (Model $record): string => Str::headline($record->name))
                ->multiple()
                ->preload()
                ->helperText('Roles given automatically to the login of whoever holds this position, or is acting in it, for as long as they do. Removed again when they leave it.'),
        ], fn ($field): bool => $withAccess || ! ($field instanceof Select && $field->getName() === 'roles')));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('name')
                    ->formatStateUsing(fn ($record) => $record->getTranslation('name', 'en'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('default_salary_grade')
                    ->label('Default grade')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('roles.name')
                    ->label('System access')
                    ->formatStateUsing(fn (string $state): string => Str::headline($state))
                    ->badge()
                    ->placeholder('—'),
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
                    ->formatStateUsing(fn ($record) => $record->createdBy?->name)
                    ->toggleable(isToggledHiddenByDefault: true),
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
            'index' => Pages\ListPositions::route('/'),
            'create' => Pages\CreatePosition::route('/create'),
            'edit' => Pages\EditPosition::route('/{record}/edit'),
        ];
    }

    // Global search configuration

    protected static bool $isGloballySearchable = true;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;
}
