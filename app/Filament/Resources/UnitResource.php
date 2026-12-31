<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Concerns\HeadOfEstimates;
use App\Filament\Resources\UnitResource\Pages;
use App\Models\Department;
use App\Models\Employer;
use App\Models\Unit;
use App\Services\DefaultManagerService;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class UnitResource extends Resource
{
    use HasTranslatableFields;

    protected static ?string $model = Unit::class;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::RectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Organization';

    protected static ?int $navigationSort = 2;

    protected static bool $isGloballySearchable = true;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('department_id')
                    ->label('Department')
                    ->native(false)
                    ->options(fn (): array => static::departmentOptions())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, string $operation) => $operation === 'create' ? $set('head_employer_id', null) : null)
                    ->helperText('Moving a unit to another department also moves its employees.'),
                static::headSelect(fn (Get $get): ?int => $get('department_id') ? (int) $get('department_id') : null),
                HeadOfEstimates::field(fn (Get $get): ?Department => Department::find($get('department_id'))),
                static::translatableTabs('name', 'Unit Name', required: true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['head', 'department.ministry']))
            ->columns([
                TextColumn::make('name')
                    ->formatStateUsing(fn (Unit $record): string => $record->getTranslation('name', 'en'))
                    ->searchable(),
                TextColumn::make('department.name')
                    ->label('Department')
                    ->formatStateUsing(fn (Unit $record): ?string => $record->department?->getTranslation('name', 'en'))
                    ->description(fn (Unit $record): ?string => $record->department?->ministry?->getTranslation('name', 'en'))
                    ->sortable(),
                TextColumn::make('head.full_name')
                    ->label('Head')
                    ->formatStateUsing(fn (Unit $record): ?string => $record->head?->getTranslation('full_name', 'en'))
                    ->placeholder('No head'),
                HeadOfEstimates::column(),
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
                    ->formatStateUsing(fn (Unit $record): ?string => $record->createdBy?->name)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('department_id')
                    ->label('Department')
                    ->options(fn (): array => static::departmentOptions())
                    ->searchable()
                    ->native(false),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make()
                    ->visible(fn (Unit $record): bool => $record->isDeletable()),
            ])
            ->defaultSort('department_id');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUnits::route('/'),
            'create' => Pages\CreateUnit::route('/create'),
            'edit' => Pages\EditUnit::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Department' => $record->department?->displayName()]);
    }

    /**
     * Choose a unit's head from its own members and the department's staff.
     *
     * @param  callable(Get): ?int  $departmentId
     */
    public static function headSelect(callable $departmentId, ?Unit $unit = null): Select
    {
        return Select::make('head_employer_id')
            ->label('Head of unit')
            ->native(false)
            ->searchable()
            ->placeholder('No head')
            ->options(function (Get $get, ?Model $record) use ($departmentId, $unit): array {
                $unitId = $unit?->id ?? ($record instanceof Unit ? $record->id : null);
                $department = Department::find($departmentId($get));

                return Employer::query()
                    ->where(fn (Builder $query) => $query
                        ->where(fn (Builder $query) => $query->where('department_id', $department?->id ?? 0)->whereNull('unit_id'))
                        ->when($unitId, fn (Builder $query) => $query->orWhere('unit_id', $unitId)))
                    ->whereKeyNot(($department ? app(DefaultManagerService::class)->departmentHead($department)?->id : null) ?? 0)
                    ->ableToManage()
                    ->with('position')
                    ->orderBy('full_name->en')
                    ->get()
                    ->mapWithKeys(fn (Employer $person): array => [$person->id => static::personLabel($person)])
                    ->all();
            })
            ->getOptionLabelUsing(fn ($value): ?string => ($person = Employer::find($value)) ? static::personLabel($person) : null)
            ->helperText('Optional. The head reports to the head of the department, and approves leave for the unit first. Without a head, the unit reports straight to the department.');
    }

    /**
     * Choose a unit in the department picked in another field. Hidden while that department has no units.
     */
    public static function select(string $name = 'unit_id', string $departmentField = 'department_id'): Select
    {
        return Select::make($name)
            ->label('Unit')
            ->native(false)
            ->placeholder('None')
            ->options(fn (Get $get): array => static::optionsIn($get($departmentField)))
            ->visible(fn (Get $get): bool => static::optionsIn($get($departmentField)) !== []);
    }

    /** @return array<int, string> */
    public static function optionsIn(int|string|null $departmentId): array
    {
        if (blank($departmentId)) {
            return [];
        }

        return Unit::query()->where('department_id', $departmentId)->orderBy('name->en')->get()
            ->mapWithKeys(fn (Unit $unit): array => [$unit->id => $unit->displayName()])->all();
    }

    /** @return array<string, array<int, string>> Units grouped by department. */
    public static function groupedOptions(): array
    {
        return Unit::with('department.ministry')->orderBy('name->en')->get()
            ->groupBy(fn (Unit $unit): string => $unit->department->displayName().' · '.$unit->department->ministry?->displayName())
            ->map(fn ($units): array => $units->mapWithKeys(fn (Unit $unit): array => [$unit->id => $unit->displayName()])->all())
            ->all();
    }

    /** The "Unit" column of any table of employees, or of records that have one (e.g. "employer.unit.name"). */
    public static function column(string $name = 'unit.name'): TextColumn
    {
        return TextColumn::make($name)
            ->label('Unit')
            ->formatStateUsing(fn (Model $record): ?string => data_get($record, str($name)->beforeLast('.')->toString())?->displayName())
            ->placeholder('—');
    }

    public static function filter(): SelectFilter
    {
        return SelectFilter::make('unit_id')
            ->label('Unit')
            ->options(fn (): array => static::groupedOptions())
            ->native(false)
            ->searchable();
    }

    /** @return array<string, array<int, string>> Departments grouped by ministry. */
    public static function departmentOptions(): array
    {
        return Department::with('ministry')->orderBy('name->en')->get()
            ->groupBy(fn (Department $department): string => $department->ministry?->displayName() ?? 'No ministry')
            ->map(fn ($departments): array => $departments->mapWithKeys(fn (Department $department): array => [$department->id => $department->displayName()])->all())
            ->all();
    }

    public static function personLabel(Employer $person): string
    {
        return $person->getTranslation('full_name', 'en').($person->position ? ' — '.$person->position->getTranslation('name', 'en') : '');
    }
}
