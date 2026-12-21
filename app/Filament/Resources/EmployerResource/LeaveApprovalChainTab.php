<?php

namespace App\Filament\Resources\EmployerResource;

use App\Models\Department;
use App\Models\Employer;
use App\Models\Ministry;
use App\Models\Position;
use App\Services\LeaveApprovalChain;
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
                    ->description('Who approves this employee\'s leave, in order. Steps set by position follow whoever holds the position, so acting appointments are covered automatically.')
                    ->headerActions([static::editAction(), static::resetAction()])
                    ->schema([
                        View::make('filament.forms.leave-approval-chain')
                            ->viewData(fn (?Employer $record): array => ['chain' => static::diagram($record)]),
                    ]),
            ]);
    }

    /**
     * @return array{employee: string, custom: bool, steps: array<int, array<string, mixed>>}
     */
    public static function diagram(?Employer $employee): array
    {
        if (! $employee) {
            return ['employee' => '', 'custom' => false, 'steps' => []];
        }

        $chain = app(LeaveApprovalChain::class);

        return [
            'employee' => $employee->getTranslation('full_name', 'en'),
            'custom' => $chain->isCustom($employee),
            'steps' => array_map(fn (array $step): array => ['type' => $step['type'], ...$chain->describe($step)], $chain->for($employee)),
        ];
    }

    private static function editAction(): Action
    {
        return Action::make('editLeaveChain')
            ->label('Edit chain')
            ->icon(Heroicon::PencilSquare)
            ->visible(fn (string $operation): bool => $operation === 'edit')
            ->modalHeading('Edit leave approval chain')
            ->modalDescription('Add, remove or drag steps into order. Choose a position so whoever holds it (or acts in it) approves, a person by name, or a role such as HR.')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('Save chain')
            ->fillForm(fn (Employer $record): array => ['steps' => app(LeaveApprovalChain::class)->for($record)])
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
            ->modalDescription('The chain will follow the chain of command again: the employee\'s managers up to the head of their unit, then the final approver.')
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
                    LeaveApprovalChain::TYPE_EMPLOYEE => 'Person',
                    LeaveApprovalChain::TYPE_ROLE => 'Role',
                ])
                ->icons([
                    LeaveApprovalChain::TYPE_POSITION => Heroicon::Briefcase,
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
                        ->afterStateUpdated(fn (Set $set) => $set('department_id', null)),
                    Select::make('department_id')
                        ->label('Department')
                        ->native(false)
                        ->placeholder('Whole ministry')
                        ->options(fn (Get $get): array => Department::where('ministry_id', $get('ministry_id'))->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->displayName()])->all())
                        ->default($employee->department_id)
                        ->live(),
                ]),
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
                ->helperText('Anyone whose login has this role can approve, including through a position.')
                ->required()
                ->live(),
            Text::make(fn (Get $get): string => static::whoNow([
                'type' => $get('type'),
                'position_id' => $get('position_id'),
                'ministry_id' => $get('ministry_id'),
                'department_id' => $get('department_id'),
                'employer_id' => $get('employer_id'),
                'role_id' => $get('role_id'),
            ]))
                ->color('gray'),
        ];
    }

    /** @param  array<string, mixed>  $step */
    private static function whoNow(array $step): string
    {
        if (blank($step['type'] ?? null) || ($step['type'] === LeaveApprovalChain::TYPE_POSITION && blank($step['position_id'])) || ($step['type'] === LeaveApprovalChain::TYPE_EMPLOYEE && blank($step['employer_id']))) {
            return ' ';
        }

        if ($step['type'] === LeaveApprovalChain::TYPE_ROLE) {
            return ' ';
        }

        $description = app(LeaveApprovalChain::class)->describe(static::clean([$step])[0] ?? $step);

        return match (true) {
            $description['missing'] => 'Nobody can approve this step right now.',
            $description['people'] === [] => 'Approved by '.$description['title'].'.',
            default => ($step['type'] === LeaveApprovalChain::TYPE_POSITION ? 'Currently: ' : 'Covered by: ').implode(', ', $description['people']),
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
                LeaveApprovalChain::TYPE_POSITION => ['type' => LeaveApprovalChain::TYPE_POSITION, 'position_id' => $int($step['position_id'] ?? null), 'ministry_id' => $int($step['ministry_id'] ?? null), 'department_id' => $int($step['department_id'] ?? null)],
                LeaveApprovalChain::TYPE_EMPLOYEE => ['type' => LeaveApprovalChain::TYPE_EMPLOYEE, 'employer_id' => $int($step['employer_id'] ?? null)],
                default => ['type' => LeaveApprovalChain::TYPE_ROLE, 'role_id' => $int($step['role_id'] ?? null)],
            })
            ->all();
    }
}
