<?php

namespace App\Filament\Resources\AllowanceResource;

use App\Filament\Resources\AllowanceResource;
use App\Models\Allowance;
use App\Models\Employer;
use App\Models\Position;
use App\Services\AllowanceService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Allowances drawn as cards with their own edit buttons, for a position or an employee. Changes are saved straight away.
 */
class AllowanceCards
{
    public static function forPosition(): Section
    {
        return static::section()
            ->description('Everyone who holds this position gets these. Whether people acting in it do too depends on the acting policy on the Allowances page. Exceptions for one person are made under Pay on the employee. Saved straight away.')
            ->schema([
                static::cards()->viewData(fn (?Position $record): array => static::positionData($record)),
            ]);
    }

    public static function forEmployee(): Section
    {
        return static::section()
            ->description('These come from the position. Change, add or turn one off for this employee only. Saved straight away.')
            ->schema([
                static::cards()->viewData(fn (?Employer $record, Get $get): array => static::employeeData($record, filled($get('position_id')) ? (int) $get('position_id') : null)),
            ]);
    }

    private static function section(): Section
    {
        return Section::make('Allowances')
            ->key('allowances')
            ->icon(Heroicon::Gift)
            ->columnSpanFull();
    }

    private static function cards(): View
    {
        return View::make('filament.forms.allowance-cards')
            ->key('allowanceCards')
            ->registerActions([static::addAction(), static::editAction(), static::turnOffAction(), static::resetAction(), static::removeAction()]);
    }

    /** @return array<string, mixed> */
    private static function positionData(?Position $position): array
    {
        return [
            'owner' => 'position',
            'saved' => $position !== null,
            'lines' => $position ? app(AllowanceService::class)->forPosition(Position::findOrFail($position->id)) : collect(),
            'pay' => null,
        ];
    }

    /**
     * Uses the position chosen in the form, so switching position shows its allowances before saving.
     *
     * @return array<string, mixed>
     */
    private static function employeeData(?Employer $record, ?int $positionId): array
    {
        $service = app(AllowanceService::class);
        $employee = $record ? Employer::findOrFail($record->id) : new Employer;
        $position = $positionId ? Position::find($positionId) : null;
        $employee->position_id = $positionId;
        $employee->setRelation('position', $position);

        if (! $record) {
            $employee->setRelation('allowances', $employee->newCollection());
        }

        $compensation = $record?->currentCompensation();
        $basic = $compensation ? (float) $compensation->basic_salary : null;
        $acting = $record ? $service->acting($employee) : null;
        $inherits = $service->inheritsWhileActing($employee);
        $basisSalary = $service->basisSalary($employee, $basic);
        $lines = $service->forEmployee($employee, $basic);
        $allowances = (float) $lines->sum('amount');
        $other = $service->templateEarnings($compensation);

        return [
            'owner' => 'employee',
            'saved' => $record !== null,
            'position' => ($inherits ? $position : $service->ownPosition($employee))?->getTranslation('name', 'en'),
            'acting' => $acting ? [
                'position' => $position?->getTranslation('name', 'en'),
                'until' => $acting->effective_to?->toFormattedDateString(),
                'inherits' => $inherits,
                'basis' => $basisSalary !== $basic ? $basisSalary : null,
            ] : null,
            'lines' => $lines,
            'pay' => $compensation ? [
                'currency' => $compensation->currency_code,
                'basic' => $basic,
                'allowances' => $allowances,
                'other' => $other,
                'total' => $basic + $allowances + $other,
            ] : null,
        ];
    }

    private static function addAction(): Action
    {
        return Action::make('addAllowance')
            ->label('Add allowance')
            ->icon(Heroicon::Plus)
            ->color('gray')
            ->visible(fn (string $operation, ?Model $record): bool => static::canEdit($operation, $record))
            ->modalHeading('Add an allowance')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Add')
            ->schema(fn (Model $record): array => [
                Select::make('allowance_id')
                    ->label('Allowance')
                    ->native(false)
                    ->searchable()
                    ->options(fn (): array => static::available($record))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        if ($allowance = Allowance::find($state)) {
                            $set('calculation_type', $allowance->calculation_type->value);
                            $set('value', $allowance->value);
                        }
                    })
                    ->createOptionForm(Gate::allows('create', Allowance::class) ? AllowanceResource::fields() : null)
                    ->createOptionUsing(fn (array $data): int => Allowance::create($data)->id)
                    ->helperText(static::available($record) === [] ? 'Every allowance is already here.' : null),
                ...AllowanceResource::amountFields(salary: static::salary($record)),
            ])
            ->action(fn (array $data, Model $record) => static::save($record, Allowance::findOrFail($data['allowance_id']), $data));
    }

    private static function editAction(): Action
    {
        return static::cardAction('editAllowance', 'Edit', Heroicon::PencilSquare)
            ->modalHeading(fn (array $arguments): string => 'Edit '.static::allowance($arguments)->getTranslation('name', 'en'))
            ->modalDescription(fn (Model $record): string => $record instanceof Position ? 'Changes it for everyone in this position who has no amount of their own.' : 'Changes it for this employee only.')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Save')
            ->fillForm(function (array $arguments, Model $record): array {
                $line = static::line($record, static::allowance($arguments));

                return ['calculation_type' => $line['type']->value, 'value' => $line['value']];
            })
            ->schema(fn (Model $record): array => AllowanceResource::amountFields(salary: static::salary($record)))
            ->action(fn (array $arguments, array $data, Model $record) => static::save($record, static::allowance($arguments), $data));
    }

    private static function turnOffAction(): Action
    {
        return static::cardAction('turnOffAllowance', 'Turn off', Heroicon::NoSymbol)
            ->color('gray')
            ->action(function (array $arguments, Employer $record): void {
                $allowance = static::allowance($arguments);
                app(AllowanceService::class)->turnOff($record, $allowance);
                static::notify($allowance->getTranslation('name', 'en').' turned off for this employee');
            });
    }

    /** Follow the position again: undoes a changed amount or a turned off allowance. */
    private static function resetAction(): Action
    {
        return static::cardAction('resetAllowance', 'Use position\'s', Heroicon::ArrowUturnLeft)
            ->label(fn (array $arguments): string => ($arguments['off'] ?? false) ? 'Turn back on' : 'Use position\'s')
            ->color('gray')
            ->action(function (array $arguments, Employer $record): void {
                $allowance = static::allowance($arguments);
                app(AllowanceService::class)->reset($record, $allowance);
                static::notify($allowance->getTranslation('name', 'en').' follows the position again');
            });
    }

    private static function removeAction(): Action
    {
        return static::cardAction('removeAllowance', 'Remove', Heroicon::Trash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => 'Remove '.static::allowance($arguments)->getTranslation('name', 'en').'?')
            ->modalDescription(fn (Model $record): string => $record instanceof Position
                ? 'People in this position stop getting it, except those with an amount of their own.'
                : 'This employee stops getting it.')
            ->action(function (array $arguments, Model $record): void {
                $allowance = static::allowance($arguments);
                app(AllowanceService::class)->reset($record, $allowance);
                static::notify($allowance->getTranslation('name', 'en').' removed');
            });
    }

    private static function cardAction(string $name, string $label, Heroicon $icon): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->link()
            ->size(Size::Small)
            ->visible(fn (string $operation, ?Model $record): bool => static::canEdit($operation, $record));
    }

    /** An employee's own allowances cannot be edited while the acting position's replace them. */
    private static function canEdit(string $operation, ?Model $record): bool
    {
        return $operation === 'edit' && $record !== null && Gate::allows('update', $record)
            && ! ($record instanceof Employer && app(AllowanceService::class)->inheritsWhileActing($record));
    }

    /** @param  array<string, mixed>  $arguments */
    private static function allowance(array $arguments): Allowance
    {
        return Allowance::findOrFail($arguments['allowance'] ?? null);
    }

    /** @return array<string, mixed> */
    private static function line(Position|Employer $owner, Allowance $allowance): array
    {
        $service = app(AllowanceService::class);
        $owner = $owner::findOrFail($owner->id);

        return ($owner instanceof Position ? $service->forPosition($owner) : $service->forEmployee($owner))
            ->first(fn (array $line): bool => $line['allowance']->is($allowance))
            ?? ['type' => $allowance->calculation_type, 'value' => $allowance->value];
    }

    /** @return array<int, string> Allowances the position or employee does not have yet. */
    private static function available(Position|Employer $owner): array
    {
        $service = app(AllowanceService::class);
        $owner = $owner::findOrFail($owner->id);
        $taken = ($owner instanceof Position ? $service->forPosition($owner) : $service->forEmployee($owner))->pluck('allowance.id');

        return Allowance::query()->whereKeyNot($taken->all())->get()
            ->mapWithKeys(fn (Allowance $allowance): array => [$allowance->id => $allowance->getTranslation('name', 'en')])
            ->sort()
            ->all();
    }

    /** The employee's salary, for the live "comes to" amount; positions have none. */
    private static function salary(Position|Employer $owner): ?\Closure
    {
        $compensation = $owner instanceof Employer ? $owner->currentCompensation() : null;

        return $compensation ? fn (): array => ['basic' => app(AllowanceService::class)->basisSalary($owner, (float) $compensation->basic_salary), 'currency' => $compensation->currency_code] : null;
    }

    /** @param  array<string, mixed>  $data */
    private static function save(Position|Employer $owner, Allowance $allowance, array $data): void
    {
        app(AllowanceService::class)->set($owner, $allowance, AllowanceResource::calculationType($data['calculation_type']), (float) $data['value']);
        static::notify($allowance->getTranslation('name', 'en').' saved');
    }

    private static function notify(string $title): void
    {
        Notification::make()->success()->title($title)->send();
    }
}
