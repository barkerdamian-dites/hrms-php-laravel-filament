<?php

namespace App\Filament\Pages;

use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Filament\Resources\EmployerResource;
use App\Models\Department;
use App\Models\Employer;
use App\Models\EmploymentAction;
use App\Models\Ministry;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reporting lines inside one ministry, department or unit, drawn as a tree from each employee's manager.
 * Opened from the Organization Chart; not listed in the navigation.
 */
class TeamChart extends Page
{
    protected static ?string $slug = 'organization-chart/team';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.team-chart';

    #[Url]
    public ?int $ministry = null;

    #[Url]
    public ?int $department = null;

    #[Url]
    public ?int $unit = null;

    /** Only the staff directly under the ministry, not in any department. */
    #[Url]
    public bool $office = false;

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Employer::class);
    }

    public function mount(): void
    {
        abort_unless($this->scopeUnit() !== null, 404);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->scopeUnit()?->displayName() ?? 'Team Chart';
    }

    public function getSubheading(): ?string
    {
        $unit = $this->scopeUnit();

        return match (true) {
            $unit instanceof Unit => 'Unit of '.$unit->department->displayName().' · reporting lines',
            $unit instanceof Department => 'Department of '.$unit->ministry?->displayName().' · reporting lines',
            $this->office => ($unit?->is_governor_office ? 'Governor\'s Office staff' : 'Ministry office').' · staff not in a department',
            default => ($unit?->is_governor_office ? 'Governor\'s Office' : 'Ministry').' · reporting lines',
        };
    }

    /**
     * @return array<int, string>
     */
    public function getBreadcrumbs(): array
    {
        $unit = $this->scopeUnit();
        $department = $unit instanceof Unit ? $unit->department : $unit;

        return array_filter([
            OrganizationChart::getUrl() => 'Government Structure',
            ...($department instanceof Department && $department->ministry ? [static::getUrl(['ministry' => $department->ministry_id]) => $department->ministry->displayName()] : []),
            ...($unit instanceof Unit ? [static::getUrl(['department' => $unit->department_id]) => $unit->department->displayName()] : []),
            'Team chart',
        ]);
    }

    private function scopeUnit(): Ministry|Department|Unit|null
    {
        if ($this->unit) {
            return Unit::with('department.ministry')->find($this->unit);
        }

        if ($this->department) {
            return Department::with('ministry')->find($this->department);
        }

        return $this->ministry ? Ministry::find($this->ministry) : null;
    }

    /**
     * Employees in scope, with the people reporting to each.
     *
     * @return Collection<int, Employer>
     */
    private function employees(): Collection
    {
        return Employer::query()
            ->when($this->unit, fn ($query) => $query->where('unit_id', $this->unit))
            ->when(! $this->unit && $this->department, fn ($query) => $query->where('department_id', $this->department))
            ->when(! $this->unit && ! $this->department, fn ($query) => $query->where('ministry_id', $this->ministry))
            ->when(! $this->unit && ! $this->department && $this->office, fn ($query) => $query->whereNull('department_id'))
            ->with(['position', 'unit', 'department', 'ministry', 'employmentStatus', 'activeActing.toPosition', 'manager'])
            ->orderBy('full_name->en')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $employees = $this->employees();
        $ids = $employees->pluck('id')->flip();
        $childrenByManager = $employees->groupBy(fn (Employer $employee) => $ids->has($employee->manager_id) ? $employee->manager_id : 'root');

        $unit = $this->scopeUnit();

        return [
            'place' => $unit,
            'isUnit' => $unit instanceof Unit,
            'isDepartment' => $unit instanceof Department,
            'roots' => $childrenByManager->get('root', collect()),
            'childrenByManager' => $childrenByManager,
            'departments' => $unit instanceof Ministry ? $unit->departments()->withCount('employers')->orderBy('name->en')->get() : collect(),
            'units' => $unit instanceof Department ? $unit->units()->withCount('employers')->orderBy('name->en')->get() : collect(),
            'office' => $this->office,
            'officeCount' => $unit instanceof Ministry ? $unit->employers()->whereNull('department_id')->count() : 0,
            'totals' => [
                'employees' => $employees->count(),
                'managers' => $childrenByManager->keys()->reject(fn ($key) => $key === 'root')->count(),
                'acting' => $employees->filter(fn (Employer $employee) => $employee->activeActing !== null)->count(),
                'suspended' => $employees->filter(fn (Employer $employee) => $employee->employmentStatus?->code === 'suspended')->count(),
            ],
            'canChangeManager' => Gate::allows('update', new Employer),
            'pendingActions' => EmploymentAction::query()
                ->whereIn('employer_id', $employees->pluck('id'))
                ->where('status', EmploymentActionStatus::Pending)
                ->pluck('type', 'employer_id'),
        ];
    }

    public function employeeUrl(Employer $employee): string
    {
        return EmployerResource::getUrl('view', ['record' => $employee]);
    }

    /** Re-parent an employee by dropping them onto someone else (or onto "no manager"). */
    public function changeManagerAction(): Action
    {
        return Action::make('changeManager')
            ->requiresConfirmation()
            ->icon(Heroicon::ArrowsRightLeft)
            ->modalHeading(fn (array $arguments): string => 'Change manager of '.(Employer::find($arguments['employee'] ?? null)?->getTranslation('full_name', 'en') ?? 'employee'))
            ->modalDescription(function (array $arguments): string {
                $manager = filled($arguments['manager'] ?? null) ? Employer::find($arguments['manager']) : null;

                return $manager
                    ? 'They will report to '.$manager->getTranslation('full_name', 'en').'. Their own team moves with them.'
                    : 'They will no longer report to anyone in the system.';
            })
            ->modalSubmitActionLabel('Change manager')
            ->authorize(fn (): bool => Gate::allows('update', new Employer))
            ->action(function (array $arguments, Action $action): void {
                $employee = Employer::findOrFail($arguments['employee']);
                $managerId = filled($arguments['manager'] ?? null) ? (int) $arguments['manager'] : null;

                if ($managerId !== null && $this->wouldCreateCycle($employee, $managerId)) {
                    Notification::make()
                        ->title('That would create a loop')
                        ->body('An employee cannot report to someone in their own team.')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                $employee->update(['manager_id' => $managerId, 'manager_set_manually' => true]);

                Notification::make()->title('Manager changed')->success()->send();
            });
    }

    /** True when the proposed manager is the employee or sits beneath them. */
    public function wouldCreateCycle(Employer $employee, int $managerId): bool
    {
        $seen = [];
        $current = $managerId;

        while ($current !== null && ! isset($seen[$current])) {
            if ($current === $employee->id) {
                return true;
            }

            $seen[$current] = true;
            $current = Employer::whereKey($current)->value('manager_id');
        }

        return false;
    }

    public static function actingLabel(Employer $employee): ?string
    {
        $acting = $employee->activeActing;

        if (! $acting || $acting->type !== EmploymentActionType::Acting) {
            return null;
        }

        return 'Acting '.($acting->toPosition?->getTranslation('name', 'en') ?? '').($acting->effective_to ? ' until '.$acting->effective_to->toFormattedDateString() : '');
    }
}
