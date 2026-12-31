<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasTranslatableFields;
use App\Filament\Concerns\HeadOfEstimates;
use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\UnitResource;
use App\Models\Department;
use App\Models\Employer;
use App\Models\Ministry;
use App\Models\Unit;
use App\Services\DefaultManagerService;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Visual editor for the government structure: Governor's Office → Ministries → Departments → Units.
 */
class OrganizationChart extends Page
{
    use HasPageShield;
    use HasTranslatableFields;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::Squares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Organization';

    protected static ?string $navigationLabel = 'Organization Chart';

    protected static ?int $navigationSort = 0;

    protected static ?string $title = 'Government Structure';

    protected string $view = 'filament.pages.organization-chart';

    public function getSubheading(): ?string
    {
        return 'Governor\'s Office → Ministries → Departments → Units. Staff directly under a ministry (e.g. a Permanent Secretary) are shown in its Ministry office box. Click a name to see its employee chart; drag a department onto another ministry to move it.';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $units = Ministry::query()
            ->hierarchyOrder()
            ->withCount('employers')
            ->with(['departments' => fn ($query) => $query->withCount('employers')->with(['head', 'units' => fn ($query) => $query->withCount('employers')->with('head')->orderBy('name->en')])->orderBy('name->en')])
            ->get();

        $governorOffice = $units->firstWhere('is_governor_office', true);

        return [
            'governorOffice' => $governorOffice,
            'departmentHeads' => $units->flatMap->departments->mapWithKeys(fn (Department $department): array => [$department->id => app(DefaultManagerService::class)->departmentHead($department)]),
            'ministryStaff' => Employer::query()
                ->whereNull('department_id')
                ->whereIn('ministry_id', $units->modelKeys())
                ->with('position')
                ->orderBy('full_name->en')
                ->get()
                ->groupBy('ministry_id'),
            'ministries' => $units->where('is_governor_office', false)->values(),
            'totals' => [
                'ministries' => $units->where('is_governor_office', false)->count(),
                'departments' => $units->sum(fn (Ministry $unit): int => $unit->departments->count()),
                'units' => $units->sum(fn (Ministry $unit): int => $unit->departments->sum(fn (Department $department): int => $department->units->count())),
                'employees' => $units->sum('employers_count'),
            ],
            'can' => [
                'createMinistry' => Gate::allows('create', Ministry::class),
                'updateMinistry' => Gate::allows('update', $governorOffice ?? new Ministry),
                'deleteMinistry' => Gate::allows('delete', $governorOffice ?? new Ministry),
                'createDepartment' => Gate::allows('create', Department::class),
                'updateDepartment' => Gate::allows('update', new Department),
                'deleteDepartment' => Gate::allows('delete', new Department),
                'createUnit' => Gate::allows('create', Unit::class),
                'updateUnit' => Gate::allows('update', new Unit),
                'deleteUnit' => Gate::allows('delete', new Unit),
            ],
        ];
    }

    public function createMinistryAction(): Action
    {
        return Action::make('createMinistry')
            ->label('Add Ministry')
            ->icon(Heroicon::Plus)
            ->modalHeading('Add a ministry')
            ->modalDescription('The ministry is placed directly under the Governor\'s Office.')
            ->modalSubmitActionLabel('Add ministry')
            ->authorize(fn (): bool => Gate::allows('create', Ministry::class))
            ->schema([
                static::translatableTabs('name', 'Ministry Name', required: true),
                static::translatableTabs('address', 'Address'),
                HeadOfEstimates::field(),
            ])
            ->action(function (array $data): void {
                $ministry = Ministry::create($data);

                Notification::make()->title("{$ministry->displayName()} added")->success()->send();
            });
    }

    public function editMinistryAction(): Action
    {
        return Action::make('editMinistry')
            ->modalHeading(fn (array $arguments): string => 'Edit '.$this->findMinistry($arguments)->displayName())
            ->modalSubmitActionLabel('Save')
            ->authorize(fn (array $arguments): bool => Gate::allows('update', $this->findMinistry($arguments)))
            ->fillForm(fn (array $arguments): array => [
                'name' => $this->findMinistry($arguments)->getTranslations('name'),
                'address' => $this->findMinistry($arguments)->getTranslations('address'),
                'head_of_estimates' => $this->findMinistry($arguments)->head_of_estimates,
            ])
            ->schema([
                static::translatableTabs('name', 'Name', required: true),
                static::translatableTabs('address', 'Address'),
                HeadOfEstimates::field(),
            ])
            ->action(function (array $data, array $arguments): void {
                $this->findMinistry($arguments)->update($data);

                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function deleteMinistryAction(): Action
    {
        return Action::make('deleteMinistry')
            ->requiresConfirmation()
            ->color('danger')
            ->modalHeading(fn (array $arguments): string => 'Delete '.$this->findMinistry($arguments)->displayName().'?')
            ->modalDescription('This cannot be undone.')
            ->modalSubmitActionLabel('Delete')
            ->authorize(fn (array $arguments): bool => Gate::allows('delete', $this->findMinistry($arguments)))
            ->action(function (array $arguments): void {
                $ministry = $this->findMinistry($arguments);

                if (! $ministry->isDeletable()) {
                    Notification::make()
                        ->title('This ministry cannot be deleted')
                        ->body('Move or remove its departments and employees first.')
                        ->danger()
                        ->send();

                    return;
                }

                $ministry->delete();

                Notification::make()->title('Ministry deleted')->success()->send();
            });
    }

    public function createDepartmentAction(): Action
    {
        return Action::make('createDepartment')
            ->modalHeading(fn (array $arguments): string => 'Add a department to '.$this->findMinistry($arguments)->displayName())
            ->modalSubmitActionLabel('Add department')
            ->authorize(fn (): bool => Gate::allows('create', Department::class))
            ->schema(fn (array $arguments): array => [
                static::translatableTabs('name', 'Department Name', required: true),
                HeadOfEstimates::field(fn (): Ministry => $this->findMinistry($arguments)),
            ])
            ->action(function (array $data, array $arguments): void {
                $department = $this->findMinistry($arguments)->departments()->create($data);

                Notification::make()->title("{$department->displayName()} added")->success()->send();
            });
    }

    public function editDepartmentAction(): Action
    {
        return Action::make('editDepartment')
            ->modalHeading(fn (array $arguments): string => 'Edit '.$this->findDepartment($arguments)->displayName())
            ->modalSubmitActionLabel('Save')
            ->authorize(fn (array $arguments): bool => Gate::allows('update', $this->findDepartment($arguments)))
            ->fillForm(fn (array $arguments): array => [
                'ministry_id' => $this->findDepartment($arguments)->ministry_id,
                'name' => $this->findDepartment($arguments)->getTranslations('name'),
                'head_employer_id' => $this->findDepartment($arguments)->head_employer_id,
                'head_of_estimates' => $this->findDepartment($arguments)->head_of_estimates,
            ])
            ->schema(fn (array $arguments): array => [
                Select::make('ministry_id')
                    ->label('Ministry / Office')
                    ->native(false)
                    ->options(fn (): array => $this->unitOptions())
                    ->required()
                    ->live()
                    ->helperText('Changing this moves the department with its units and employees.'),
                DepartmentResource::headSelect($this->findDepartment($arguments)),
                HeadOfEstimates::field(fn (Get $get): ?Ministry => Ministry::find($get('ministry_id'))),
                static::translatableTabs('name', 'Department Name', required: true),
            ])
            ->action(function (array $data, array $arguments): void {
                $department = $this->findDepartment($arguments);

                $department->update(['name' => $data['name'], 'head_employer_id' => $data['head_employer_id'] ?? null, 'head_of_estimates' => $data['head_of_estimates'] ?? null]);
                $department->moveToMinistry(Ministry::findOrFail($data['ministry_id']));

                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function deleteDepartmentAction(): Action
    {
        return Action::make('deleteDepartment')
            ->requiresConfirmation()
            ->color('danger')
            ->modalHeading(fn (array $arguments): string => 'Delete '.$this->findDepartment($arguments)->displayName().'?')
            ->modalDescription('This cannot be undone.')
            ->modalSubmitActionLabel('Delete')
            ->authorize(fn (array $arguments): bool => Gate::allows('delete', $this->findDepartment($arguments)))
            ->action(function (array $arguments): void {
                $department = $this->findDepartment($arguments);

                if (! $department->isDeletable()) {
                    Notification::make()
                        ->title('This department cannot be deleted')
                        ->body('It still has units or employees. Move or remove them first.')
                        ->danger()
                        ->send();

                    return;
                }

                $department->delete();

                Notification::make()->title('Department deleted')->success()->send();
            });
    }

    public function moveDepartmentAction(): Action
    {
        return Action::make('moveDepartment')
            ->requiresConfirmation()
            ->icon(Heroicon::ArrowsRightLeft)
            ->modalHeading(fn (array $arguments): string => 'Move '.$this->findDepartment($arguments)->displayName().'?')
            ->modalDescription(function (array $arguments): string {
                $department = $this->findDepartment($arguments);
                $target = $this->findMinistry($arguments);
                $employees = $department->employers()->count();

                return "It will move from {$department->ministry?->displayName()} to {$target->displayName()}."
                    .($employees > 0 ? " Its {$employees} ".str('employee')->plural($employees).' will move with it and follow the new ministry\'s leave policies, holidays, shifts and payroll.' : '');
            })
            ->modalSubmitActionLabel('Move department')
            ->authorize(fn (array $arguments): bool => Gate::allows('update', $this->findDepartment($arguments)))
            ->action(function (array $arguments): void {
                $department = $this->findDepartment($arguments);
                $department->moveToMinistry($this->findMinistry($arguments));

                Notification::make()->title("{$department->displayName()} moved")->success()->send();
            });
    }

    public function createUnitAction(): Action
    {
        return Action::make('createUnit')
            ->modalHeading(fn (array $arguments): string => 'Add a unit to '.$this->findDepartment($arguments)->displayName())
            ->modalSubmitActionLabel('Add unit')
            ->authorize(fn (): bool => Gate::allows('create', Unit::class))
            ->schema(fn (array $arguments): array => [
                static::translatableTabs('name', 'Unit Name', required: true),
                UnitResource::headSelect(fn (): int => (int) $arguments['department']),
                HeadOfEstimates::field(fn (): Department => $this->findDepartment($arguments)),
            ])
            ->action(function (array $data, array $arguments): void {
                $unit = $this->findDepartment($arguments)->units()->create($data);

                Notification::make()->title("{$unit->displayName()} added")->success()->send();
            });
    }

    public function editUnitAction(): Action
    {
        return Action::make('editUnit')
            ->modalHeading(fn (array $arguments): string => 'Edit '.$this->findUnit($arguments)->displayName())
            ->modalSubmitActionLabel('Save')
            ->authorize(fn (array $arguments): bool => Gate::allows('update', $this->findUnit($arguments)))
            ->fillForm(fn (array $arguments): array => [
                'department_id' => $this->findUnit($arguments)->department_id,
                'name' => $this->findUnit($arguments)->getTranslations('name'),
                'head_employer_id' => $this->findUnit($arguments)->head_employer_id,
                'head_of_estimates' => $this->findUnit($arguments)->head_of_estimates,
            ])
            ->schema(fn (array $arguments): array => [
                Select::make('department_id')
                    ->label('Department')
                    ->native(false)
                    ->searchable()
                    ->options(fn (): array => UnitResource::departmentOptions())
                    ->required()
                    ->live()
                    ->helperText('Changing this moves the unit and its employees.'),
                UnitResource::headSelect(fn (Get $get): ?int => $get('department_id') ? (int) $get('department_id') : null, $this->findUnit($arguments)),
                HeadOfEstimates::field(fn (Get $get): ?Department => Department::find($get('department_id'))),
                static::translatableTabs('name', 'Unit Name', required: true),
            ])
            ->action(function (array $data, array $arguments): void {
                $unit = $this->findUnit($arguments);

                $unit->moveToDepartment(Department::findOrFail($data['department_id']));
                $unit->update(['name' => $data['name'], 'head_employer_id' => $data['head_employer_id'] ?? null, 'head_of_estimates' => $data['head_of_estimates'] ?? null]);

                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function deleteUnitAction(): Action
    {
        return Action::make('deleteUnit')
            ->requiresConfirmation()
            ->color('danger')
            ->modalHeading(fn (array $arguments): string => 'Delete '.$this->findUnit($arguments)->displayName().'?')
            ->modalDescription('This cannot be undone.')
            ->modalSubmitActionLabel('Delete')
            ->authorize(fn (array $arguments): bool => Gate::allows('delete', $this->findUnit($arguments)))
            ->action(function (array $arguments): void {
                $unit = $this->findUnit($arguments);

                if (! $unit->isDeletable()) {
                    Notification::make()
                        ->title('This unit cannot be deleted')
                        ->body('It still has employees. Move them out of the unit first.')
                        ->danger()
                        ->send();

                    return;
                }

                $unit->delete();

                Notification::make()->title('Unit deleted')->success()->send();
            });
    }

    /** @param  array<string, mixed>  $arguments */
    private function findUnit(array $arguments): Unit
    {
        return Unit::with('department')->findOrFail($arguments['unit'] ?? null);
    }

    /** @param  array<string, mixed>  $arguments */
    private function findMinistry(array $arguments): Ministry
    {
        return Ministry::findOrFail($arguments['ministry'] ?? null);
    }

    /** @param  array<string, mixed>  $arguments */
    private function findDepartment(array $arguments): Department
    {
        return Department::with('ministry')->findOrFail($arguments['department'] ?? null);
    }

    /** @return array<int, string> */
    private function unitOptions(): array
    {
        /** @var Collection<int, Ministry> $units */
        $units = Ministry::query()->hierarchyOrder()->get();

        return $units->mapWithKeys(fn (Ministry $unit): array => [$unit->id => $unit->displayName()])->all();
    }
}
