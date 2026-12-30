<?php

namespace App\Filament\Resources\EmployerResource;

use App\Enums\RoleScope;
use App\Filament\Resources\ApprovalWorkflowResource;
use App\Filament\Resources\UnitResource;
use App\Models\Department;
use App\Models\Employer;
use App\Models\LeavePolicy;
use App\Models\Ministry;
use App\Models\Position;
use App\Services\LeaveApprovalChain;
use App\Services\RoleApprovers;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * The employee's leave approval chain, drawn as a flow, with a step editor.
 */
class LeaveApprovalChainTab
{
    public static function make(): Tab
    {
        return Tab::make('Leave Approval')
            ->icon(Heroicon::CheckBadge)
            ->hiddenOn('create')
            ->schema([
                Section::make('Leave approval chain')
                    ->key('leaveApprovalChain')
                    ->description('Who approves this employee\'s leave, in order: their own chain, then the final approval set on each leave policy. Steps set by position follow whoever holds the position, so acting appointments are covered automatically.')
                    ->headerActions([static::editAction(), static::resetAction()])
                    ->schema([
                        View::make('filament.forms.leave-approval-chain')
                            ->viewData(fn (?Employer $record): array => ['chain' => static::diagram($record)]),
                    ]),
            ]);
    }

    /**
     * The employee's chain, then what each leave type adds after it, and who steps in when nobody can approve.
     *
     * @return array{employee: string, custom: bool, steps: array<int, array<string, mixed>>, finals: array<int, array{title: string, unit: ?string, people: array<int, string>, missing: bool, types: array<int, string>, kind: string}>, fallback: ?string}
     */
    public static function diagram(?Employer $employee): array
    {
        if (! $employee) {
            return ['employee' => '', 'custom' => false, 'steps' => [], 'finals' => [], 'fallback' => null];
        }

        $chain = app(LeaveApprovalChain::class);
        $steps = $chain->for($employee);

        $finals = LeavePolicy::forMinistry($employee->ministry_id)
            ->load('leaveType')
            ->groupBy(function (LeavePolicy $policy) use ($employee): string {
                $final = $policy->finalStepFor($employee);

                return match (true) {
                    ! $policy->requires_approval => 'none',
                    $final === null => 'head',
                    default => json_encode($final),
                };
            })
            ->map(function ($policies, string $key) use ($chain): array {
                $types = $policies->map(fn (LeavePolicy $policy): string => $policy->leaveType?->getTranslation('name', 'en') ?? 'Leave')->sort()->values()->all();

                return match ($key) {
                    'none' => ['kind' => 'none', 'title' => 'No approval needed', 'unit' => 'Approved as soon as it is submitted', 'people' => [], 'missing' => false, 'types' => $types],
                    'head' => ['kind' => 'head', 'title' => 'Stops at the head of the department', 'unit' => 'No further approval', 'people' => [], 'missing' => false, 'types' => $types],
                    default => ['kind' => json_decode($key, true)['type'], ...$chain->describe(json_decode($key, true)), 'types' => $types],
                };
            })
            ->sortBy(fn (array $final): int => ['head' => 0, 'role' => 1, 'position' => 1, 'none' => 2][$final['kind']] ?? 1)
            ->values()
            ->all();

        $fallback = ($roleId = $chain->fallbackRoleId()) ? $chain->describe(['type' => LeaveApprovalChain::TYPE_ROLE, 'role_id' => $roleId])['title'] : null;

        return [
            'employee' => $employee->getTranslation('full_name', 'en'),
            'custom' => $chain->isCustom($employee),
            'steps' => array_map(fn (array $step): array => ['type' => $step['type'], ...$chain->describe($step)], $steps),
            'finals' => $finals,
            'fallback' => $fallback,
        ];
    }

    private static function editAction(): Action
    {
        return Action::make('editLeaveChain')
            ->label('Edit chain')
            ->icon(Heroicon::PencilSquare)
            ->visible(fn (string $operation): bool => $operation === 'edit')
            ->modalHeading('Edit leave approval chain')
            ->modalDescription('Add, remove or drag steps into order. Choose a position so whoever holds it (or acts in it) approves, the head of a unit, a person by name, or a role. The final approver for each leave type (e.g. HR) is added after these steps automatically, from the leave policy.')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('Save chain')
            ->fillForm(fn (Employer $record): array => ['steps' => array_map(
                fn (array $step): array => $step['type'] === LeaveApprovalChain::TYPE_UNIT_HEAD ? [...$step, 'head_unit_id' => $step['unit_id']] : $step,
                app(LeaveApprovalChain::class)->for($record),
            )])
            ->schema([
                Repeater::make('steps')
                    ->hiddenLabel()
                    ->reorderable()
                    ->reorderableWithDragAndDrop()
                    ->defaultItems(0)
                    ->addActionLabel('Add approver')
                    ->itemLabel(fn (array $state): string => static::stepTitle($state))
                    ->schema(fn (Employer $record): array => static::stepFields($record)),
            ])
            ->action(function (array $data, Employer $record): void {
                $record->update(['leave_approval_chain' => static::clean($data['steps'] ?? [])]);

                Notification::make()->success()->title('Leave approval chain saved')->send();
            });
    }

    private static function resetAction(): Action
    {
        return Action::make('resetLeaveChain')
            ->label('Use default')
            ->icon(Heroicon::ArrowUturnLeft)
            ->color('gray')
            ->visible(fn (string $operation, ?Employer $record): bool => $operation === 'edit' && $record?->leave_approval_chain !== null)
            ->requiresConfirmation()
            ->modalHeading('Go back to the default chain?')
            ->modalDescription('The chain will follow the chain of command again: the employee\'s managers up to the head of their department, including the head of their unit if they are in one.')
            ->action(function (Employer $record): void {
                $record->update(['leave_approval_chain' => null]);

                Notification::make()->success()->title('Using the default chain')->send();
            });
    }

    /** @return array<int, mixed> */
    private static function stepFields(Employer $employee): array
    {
        return [
            ToggleButtons::make('type')
                ->hiddenLabel()
                ->options([
                    LeaveApprovalChain::TYPE_POSITION => 'Position',
                    LeaveApprovalChain::TYPE_UNIT_HEAD => 'Unit head',
                    LeaveApprovalChain::TYPE_EMPLOYEE => 'Person',
                    LeaveApprovalChain::TYPE_ROLE => 'Role',
                ])
                ->icons([
                    LeaveApprovalChain::TYPE_POSITION => Heroicon::Briefcase,
                    LeaveApprovalChain::TYPE_UNIT_HEAD => Heroicon::Squares2x2,
                    LeaveApprovalChain::TYPE_EMPLOYEE => Heroicon::User,
                    LeaveApprovalChain::TYPE_ROLE => Heroicon::UserGroup,
                ])
                ->inline()
                ->default(LeaveApprovalChain::TYPE_POSITION)
                ->required()
                ->live(),
            Grid::make(['default' => 1, 'sm' => 3])
                ->visible(fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_POSITION)
                ->schema([
                    Select::make('position_id')
                        ->label('Position')
                        ->native(false)
                        ->searchable()
                        ->options(fn (): array => Position::all()->mapWithKeys(fn (Position $position): array => [$position->id => $position->getTranslation('name', 'en')])->all())
                        ->required()
                        ->live(),
                    Select::make('ministry_id')
                        ->label('In ministry / office')
                        ->native(false)
                        ->searchable()
                        ->options(fn (): array => Ministry::query()->hierarchyOrder()->get()->mapWithKeys(fn (Ministry $ministry): array => [$ministry->id => $ministry->displayName()])->all())
                        ->default($employee->ministry_id)
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('department_id', null);
                            $set('unit_id', null);
                        }),
                    Select::make('department_id')
                        ->label('Department')
                        ->native(false)
                        ->placeholder('Whole ministry')
                        ->options(fn (Get $get): array => Department::where('ministry_id', $get('ministry_id'))->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->displayName()])->all())
                        ->default($employee->department_id)
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('unit_id', null)),
                    UnitResource::select()
                        ->placeholder('Whole department')
                        ->live(),
                ]),
            Select::make('head_unit_id')
                ->label('Unit')
                ->visible(fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_UNIT_HEAD)
                ->native(false)
                ->searchable()
                ->options(fn (): array => UnitResource::groupedOptions())
                ->default($employee->unit_id)
                ->helperText('Whoever heads this unit at the time approves.')
                ->required()
                ->live(),
            Select::make('employer_id')
                ->label('Person')
                ->visible(fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_EMPLOYEE)
                ->native(false)
                ->searchable()
                ->options(fn (): array => Employer::query()
                    ->whereKeyNot($employee->id)
                    ->whereDoesntHave('employmentStatus', fn ($query) => $query->where('code', 'terminated'))
                    ->with('position')
                    ->get()
                    ->mapWithKeys(fn (Employer $person): array => [$person->id => $person->getTranslation('full_name', 'en').($person->position ? ' — '.$person->position->getTranslation('name', 'en') : '')])
                    ->all())
                ->required()
                ->live(),
            Select::make('role_id')
                ->label('Role')
                ->visible(fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_ROLE)
                ->native(false)
                ->options(fn (): array => Role::query()->where('name', '!=', Utils::getSuperAdminName())->orderBy('name')->get()->mapWithKeys(fn (Role $role): array => [$role->id => Str::headline($role->name)])->all())
                ->helperText('Counts roles given to a login directly or through a position.')
                ->required()
                ->live(),
            ApprovalWorkflowResource::roleScopeSelect('employee', fn (Get $get): bool => $get('type') === LeaveApprovalChain::TYPE_ROLE),
            Text::make(fn (Get $get): string => static::whoNow([
                'type' => $get('type'),
                'position_id' => $get('position_id'),
                'ministry_id' => $get('ministry_id'),
                'department_id' => $get('department_id'),
                'unit_id' => $get('unit_id'),
                'head_unit_id' => $get('head_unit_id'),
                'employer_id' => $get('employer_id'),
                'role_id' => $get('role_id'),
                'role_scope' => $get('role_scope'),
            ], $employee))
                ->color('gray'),
        ];
    }

    /** @param  array<string, mixed>  $step */
    private static function whoNow(array $step, Employer $employee): string
    {
        if (blank($step['type'] ?? null) || ($step['type'] === LeaveApprovalChain::TYPE_POSITION && blank($step['position_id'])) || ($step['type'] === LeaveApprovalChain::TYPE_EMPLOYEE && blank($step['employer_id'])) || ($step['type'] === LeaveApprovalChain::TYPE_UNIT_HEAD && blank($step['head_unit_id']))) {
            return ' ';
        }

        if ($step['type'] === LeaveApprovalChain::TYPE_ROLE) {
            $step = app(RoleApprovers::class)->place($step, $employee->ministry_id, $employee->department_id);

            if (blank($step['role_id']) || ! app(RoleApprovers::class)->isLimited($step)) {
                return ' ';
            }

            $description = app(LeaveApprovalChain::class)->describe($step);

            return $description['missing'] ? 'Nobody in '.$description['unit'].' has this role, so this step would be skipped.' : 'Currently: '.implode(', ', $description['people']);
        }

        $description = app(LeaveApprovalChain::class)->describe(static::clean([$step])[0] ?? $step);

        return match (true) {
            $description['missing'] => 'Nobody can approve this step right now.',
            $description['people'] === [] => 'Approved by '.$description['title'].'.',
            default => ($step['type'] !== LeaveApprovalChain::TYPE_EMPLOYEE ? 'Currently: ' : 'Covered by: ').implode(', ', $description['people']),
        };
    }

    /** @param  array<string, mixed>  $state */
    private static function stepTitle(array $state): string
    {
        $type = $state['type'] ?? null;

        if (! $type) {
            return 'New step';
        }

        $complete = match ($type) {
            LeaveApprovalChain::TYPE_POSITION => filled($state['position_id'] ?? null) && filled($state['ministry_id'] ?? null),
            LeaveApprovalChain::TYPE_UNIT_HEAD => filled($state['head_unit_id'] ?? null),
            LeaveApprovalChain::TYPE_EMPLOYEE => filled($state['employer_id'] ?? null),
            default => filled($state['role_id'] ?? null),
        };

        if (! $complete) {
            return 'New step';
        }

        $description = app(LeaveApprovalChain::class)->describe(static::clean([$state])[0]);

        return $description['title'].($description['unit'] && $type === LeaveApprovalChain::TYPE_POSITION ? ' · '.$description['unit'] : '');
    }

    /**
     * Keep only what each step type needs.
     *
     * @param  array<int|string, array<string, mixed>>  $steps
     * @return array<int, array<string, mixed>>
     */
    public static function clean(array $steps): array
    {
        $int = fn (mixed $value): ?int => filled($value) ? (int) $value : null;

        return collect($steps)
            ->values()
            ->map(fn (array $step): array => match ($step['type'] ?? null) {
                LeaveApprovalChain::TYPE_POSITION => ['type' => LeaveApprovalChain::TYPE_POSITION, 'position_id' => $int($step['position_id'] ?? null), 'ministry_id' => $int($step['ministry_id'] ?? null), 'department_id' => $int($step['department_id'] ?? null), 'unit_id' => $int($step['unit_id'] ?? null)],
                LeaveApprovalChain::TYPE_UNIT_HEAD => ['type' => LeaveApprovalChain::TYPE_UNIT_HEAD, 'unit_id' => $int($step['head_unit_id'] ?? $step['unit_id'] ?? null)],
                LeaveApprovalChain::TYPE_EMPLOYEE => ['type' => LeaveApprovalChain::TYPE_EMPLOYEE, 'employer_id' => $int($step['employer_id'] ?? null)],
                default => [
                    'type' => LeaveApprovalChain::TYPE_ROLE,
                    'role_id' => $int($step['role_id'] ?? null),
                    ...(RoleScope::of($step['role_scope'] ?? null) === RoleScope::Anyone ? [] : ['role_scope' => RoleScope::of($step['role_scope'])->value]),
                ],
            })
            ->all();
    }
}
