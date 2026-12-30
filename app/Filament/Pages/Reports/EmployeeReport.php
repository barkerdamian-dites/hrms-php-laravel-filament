<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Concerns\HeadOfEstimates;
use App\Filament\Resources\EmployerResource;
use App\Filament\Resources\UnitResource;
use App\Models\Employer;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class EmployeeReport extends Page implements HasTable
{
    use HasPageShield;
    use InteractsWithTable;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::UserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Employee Directory';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Employee Directory';

    protected string $view = 'filament.pages.reports.report';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Employer::query()
                    ->with(['department', 'unit', 'position', 'ministry', 'employmentStatus', 'manager'])
            )
            ->columns([
                TextColumn::make('employee_number')
                    ->label('Employee ID')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('full_name')
                    ->label('Full Name')
                    ->formatStateUsing(fn ($record) => $record->getTranslation('full_name', 'en'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone_number_1')
                    ->label('Phone')
                    ->searchable(),
                TextColumn::make('department.name')
                    ->label('Department')
                    ->formatStateUsing(fn ($record) => $record->department?->getTranslation('name', 'en'))
                    ->sortable(),
                UnitResource::column(),
                TextColumn::make('position.name')
                    ->label('Position')
                    ->formatStateUsing(fn ($record) => $record->position?->getTranslation('name', 'en'))
                    ->sortable(),
                TextColumn::make('ministry.name')
                    ->label('Ministry')
                    ->formatStateUsing(fn ($record) => $record->ministry?->getTranslation('name', 'en'))
                    ->sortable(),
                EmployerResource::careerStreamColumn(),
                TextColumn::make('file_reference')
                    ->label('File ref. no.')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                HeadOfEstimates::employeeColumn(),
                TextColumn::make('hire_date')
                    ->label('Hire Date')
                    ->date()
                    ->sortable(),
                TextColumn::make('employmentStatus.name')
                    ->label('Status')
                    ->formatStateUsing(fn ($record) => $record->employmentStatus?->getTranslation('name', 'en'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('manager.full_name')
                    ->label('Manager')
                    ->formatStateUsing(fn ($record) => $record->manager?->getTranslation('full_name', 'en'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('ministry_id')
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('department_id')
                    ->label('Department')
                    ->relationship('department', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                UnitResource::filter(),
                SelectFilter::make('position_id')
                    ->label('Position')
                    ->relationship('position', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
                EmployerResource::careerStreamFilter(),
                HeadOfEstimates::employeeFilter(),
                SelectFilter::make('employment_status_id')
                    ->label('Employment Status')
                    ->relationship('employmentStatus', 'name')
                    ->native(false)
                    ->searchable()
                    ->preload(),
            ])
            ->defaultSort('id');
    }
}
