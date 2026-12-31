<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Resources\AllowanceResource\AllowanceCards;
use App\Filament\Resources\PositionResource\Pages;
use App\Models\Position;
use App\Models\PositionAllowance;
use BackedEnum;
use BezhanSalleh\FilamentShield\Support\Utils;
use Closure;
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

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([...static::fields(), AllowanceCards::forPosition()]);
    }

    /**
     * @return array<int, mixed> The position fields; without system access when creating a position from another form.
     */
    public static function fields(bool $withAccess = true): array
    {
        return array_values(array_filter([
            static::translatableTabs('name', 'Position Name', required: true),
            Select::make('reports_to_position_id')
                ->label('Reports to (default manager)')
                ->native(false)
                ->searchable()
                ->options(fn (?Model $record): array => Position::query()->when($record instanceof Position, fn (Builder $query) => $query->whereKeyNot($record->id))->get()->mapWithKeys(fn (Position $position): array => [$position->id => $position->getTranslation('name', 'en')])->sort()->all())
                ->rules([fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if ($record instanceof Position && $value && static::wouldLoop($record->id, (int) $value)) {
                        $fail('That position already reports up to this one.');
                    }
                }])
                ->helperText('Whoever holds that position in the same department (or ministry) becomes the default manager of people in this position, e.g. Deputy Director → Director, Director → Permanent Secretary. If it is vacant, the next position up is used. Each employee\'s manager can still be chosen by hand.'),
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
                ->helperText('Deductions for this position. Used for anyone appointed to it, including while acting in it.'),
            Select::make('roles')
                ->label('System access')
                ->relationship('roles', 'name', fn (Builder $query) => $query->where('name', '!=', Utils::getSuperAdminName()))
                ->getOptionLabelFromRecordUsing(fn (Model $record): string => Str::headline($record->name))
                ->multiple()
                ->preload()
                ->helperText('Roles given automatically to whoever holds this position, or is acting in it, for as long as they do. Anyone without an admin login gets one, with a temporary password sent to their email. The roles are removed again when they leave it.'),
        ], fn ($field): bool => $withAccess || ! ($field instanceof Select && $field->getName() === 'roles')));
    }

    /** True when making the position report to the other would create a loop. */
    public static function wouldLoop(int $positionId, int $reportsToId): bool
    {
        $seen = [];

        for ($current = $reportsToId; $current && ! in_array($current, $seen, true); $current = Position::whereKey($current)->value('reports_to_position_id')) {
            if ($current === $positionId) {
                return true;
            }

            $seen[] = $current;
        }

        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('allowances.allowance'))
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('name')
                    ->formatStateUsing(fn ($record) => $record->getTranslation('name', 'en'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('reportsTo.name')
                    ->label('Reports to')
                    ->formatStateUsing(fn (Position $record): ?string => $record->reportsTo?->getTranslation('name', 'en'))
                    ->placeholder('—'),
                TextColumn::make('default_salary_grade')
                    ->label('Default grade')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('allowances.allowance.name')
                    ->label('Allowances')
                    ->state(fn (Position $record): array => $record->allowances->map(fn (PositionAllowance $row): string => $row->allowance->getTranslation('name', 'en'))->all())
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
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
