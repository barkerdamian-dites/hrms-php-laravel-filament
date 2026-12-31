<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Concerns\HeadOfEstimates;
use App\Filament\Resources\DepartmentResource\Pages;
use App\Models\Department;
use App\Models\Employer;
use App\Models\Ministry;
use App\Services\DefaultManagerService;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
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

    protected static ?int $navigationSort = 2;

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
                    ->live()
                    ->helperText('Moving a department to another ministry also moves its units and employees.'),
                static::headSelect()->hiddenOn('create'),
                HeadOfEstimates::field(fn (Get $get): ?Ministry => Ministry::find($get('ministry_id'))),
                static::translatableTabs('name', 'Department Name', required: true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('ministry'))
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
                TextColumn::make('head')
                    ->label('Head')
                    ->state(fn (Department $record): ?string => app(DefaultManagerService::class)->departmentHead($record)?->getTranslation('full_name', 'en'))
                    ->placeholder('—'),
                HeadOfEstimates::column(),
                TextColumn::make('units_count')
                    ->label('Units')
                    ->counts('units')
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
                    ->visible(fn (Department $record): bool => $record->isDeletable()),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('ministry_id');
    }

    /** Choose the head by hand. Left empty, the head is worked out from the reporting lines and shown as a hint. */
    public static function headSelect(?Department $department = null): Select
    {
        $automatic = fn (?Department $record): ?Employer => $record ? app(DefaultManagerService::class)->departmentHead($record->replicate(['head_employer_id'])->forceFill(['id' => $record->id])) : null;

        return Select::make('head_employer_id')
            ->label('Head of department')
            ->native(false)
            ->searchable()
            ->placeholder(fn (?Department $record): string => ($person = $automatic($department ?? $record)) ? 'Automatic: '.UnitResource::personLabel($person) : 'Not clear from the reporting lines')
            ->options(fn (?Department $record): array => Employer::query()
                ->where('department_id', ($department ?? $record)?->id ?? 0)
                ->whereNull('unit_id')
                ->ableToManage()
                ->with('position')
                ->orderBy('full_name->en')
                ->get()
                ->mapWithKeys(fn (Employer $person): array => [$person->id => UnitResource::personLabel($person)])
                ->all())
            ->helperText('Heads of units report to this person. Leave empty to use whoever is at the top of the department\'s reporting lines.');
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
