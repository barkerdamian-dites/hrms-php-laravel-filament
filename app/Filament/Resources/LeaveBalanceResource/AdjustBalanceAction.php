<?php

namespace App\Filament\Resources\LeaveBalanceResource;

use App\Enums\LeaveLedgerEntryType;
use App\Models\Employer;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveType;
use App\Services\LeaveBalanceCalculator;
use App\Services\LeaveBalanceService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/**
 * Adds leave to, or takes it away from, an employee's balance by recording an adjustment dated today.
 */
class AdjustBalanceAction
{
    /**
     * For one employee's row; the closure gives the leave type to start with.
     */
    public static function forRow(Closure $leaveTypeId): Action
    {
        return self::base()
            ->label('Adjust')
            ->modalHeading(fn (Employer $record): string => 'Adjust leave for '.$record->getTranslation('full_name', 'en'))
            ->fillForm(fn (mixed $livewire): array => ['direction' => 'add', 'leave_type_id' => $leaveTypeId($livewire)])
            ->schema(fn (Employer $record): array => self::fields($record))
            ->action(fn (Employer $record, array $data) => self::adjust($record, $data));
    }

    /** With a choice of employee. */
    public static function forAnyone(): Action
    {
        return self::base()
            ->label('Adjust a balance')
            ->modalHeading('Adjust a leave balance')
            ->schema([
                Select::make('employer_id')
                    ->label('Employee')
                    ->native(false)
                    ->searchable()
                    ->options(fn (): array => Employer::query()->orderBy('full_name->en')->get()->mapWithKeys(fn (Employer $employee): array => [$employee->id => $employee->getTranslation('full_name', 'en')])->all())
                    ->required(),
                ...self::fields(),
            ])
            ->action(fn (array $data) => self::adjust(Employer::findOrFail($data['employer_id']), $data));
    }

    private static function base(): Action
    {
        return Action::make('adjustBalance')
            ->icon(Heroicon::PencilSquare)
            ->visible(fn (): bool => Gate::allows('create', LeaveLedgerEntry::class))
            ->modalDescription('Counts straight away in the current leave year, and is kept in the leave ledger.')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Save adjustment');
    }

    /** @return array<int, mixed> */
    private static function fields(?Employer $employee = null): array
    {
        return [
            Select::make('leave_type_id')
                ->label('Leave type')
                ->native(false)
                ->options(fn (): array => LeaveType::query()->orderBy('id')->get()->mapWithKeys(fn (LeaveType $type): array => [$type->id => $type->getTranslation('name', 'en')])->all())
                ->required()
                ->live()
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $employee): void {
                    $person = $employee ?? Employer::find($get('employer_id'));

                    if ($person && ! app(LeaveBalanceCalculator::class)->hasBalance($person, (int) $value)) {
                        $fail('This employee has no balance for this leave type, so there is nothing to adjust.');
                    }
                }),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                ToggleButtons::make('direction')
                    ->label('What to do')
                    ->options(['add' => 'Add leave', 'take' => 'Take away'])
                    ->icons(['add' => Heroicon::Plus, 'take' => Heroicon::Minus])
                    ->colors(['add' => 'success', 'take' => 'danger'])
                    ->inline()
                    ->default('add')
                    ->required(),
                TextInput::make('amount')
                    ->label('How much')
                    ->numeric()
                    ->step(0.5)
                    ->minValue(0.5)
                    ->maxValue(1000)
                    ->suffix(fn (Get $get): string => self::isHours($get('leave_type_id')) ? 'hours' : 'days')
                    ->required(),
            ]),
            Textarea::make('note')
                ->label('Reason')
                ->rows(2)
                ->maxLength(1000)
                ->required(),
        ];
    }

    /** @param  array{leave_type_id: int|string, direction: string, amount: float|string, note: string}  $data */
    private static function adjust(Employer $employee, array $data): void
    {
        $isHours = self::isHours($data['leave_type_id']);
        $minutes = (int) round((float) $data['amount'] * ($isHours ? 60 : 480));

        app(LeaveBalanceService::class)->recordEntry(
            employerId: $employee->id,
            ministryId: $employee->ministry_id,
            leaveTypeId: (int) $data['leave_type_id'],
            entryType: LeaveLedgerEntryType::Adjustment->value,
            amountMinutes: $data['direction'] === 'take' ? -$minutes : $minutes,
            occurredOn: today()->toDateString(),
            note: $data['note'],
        );

        $available = app(LeaveBalanceCalculator::class)->getBalance($employee, (int) $data['leave_type_id'])['minutes'];

        Notification::make()
            ->success()
            ->title('Balance adjusted')
            ->body($employee->getTranslation('full_name', 'en').' now has '.round($available / ($isHours ? 60 : 480), 1).($isHours ? ' hours' : ' days').' available.')
            ->send();
    }

    private static function isHours(int|string|null $leaveTypeId): bool
    {
        return LeaveType::find($leaveTypeId)?->default_unit === 'HOUR';
    }
}
