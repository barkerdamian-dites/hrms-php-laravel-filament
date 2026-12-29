<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum EmploymentActionType: string implements HasColor, HasIcon, HasLabel
{
    case Acting = 'acting';
    case Promotion = 'promotion';
    case Demotion = 'demotion';
    case Transfer = 'transfer';
    case Suspension = 'suspension';
    case Termination = 'termination';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Acting => Heroicon::ArrowPathRoundedSquare,
            self::Promotion => Heroicon::ArrowTrendingUp,
            self::Demotion => Heroicon::ArrowTrendingDown,
            self::Transfer => Heroicon::ArrowsRightLeft,
            self::Suspension => Heroicon::PauseCircle,
            self::Termination => Heroicon::NoSymbol,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Acting => 'Acting Appointment',
            self::Promotion => 'Promotion',
            self::Demotion => 'Demotion',
            self::Transfer => 'Transfer',
            self::Suspension => 'Suspension',
            self::Termination => 'Termination',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Acting => 'info',
            self::Promotion => 'success',
            self::Demotion => 'warning',
            self::Transfer => 'primary',
            self::Suspension => 'warning',
            self::Termination => 'danger',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Acting => 'Temporarily act in another position, usually on a higher salary, until the end date. The original position and salary are restored automatically.',
            self::Promotion => 'Move to a higher position with a new salary from the start date.',
            self::Demotion => 'Move to a lower position with a new salary from the start date.',
            self::Transfer => 'Move to another ministry, department or unit, optionally with a new position and salary.',
            self::Suspension => 'Suspend the employee for a period on full, partial or no pay. Status and pay are restored when it ends.',
            self::Termination => 'End employment on the given date. Pay stops after that date.',
        };
    }

    /** Ends on its own and is then reverted. */
    public function isTemporary(): bool
    {
        return in_array($this, [self::Acting, self::Suspension], true);
    }

    public function requiresEndDate(): bool
    {
        return $this === self::Acting;
    }

    public function changesPosition(): bool
    {
        return in_array($this, [self::Acting, self::Promotion, self::Demotion, self::Transfer], true);
    }

    public function requiresNewSalary(): bool
    {
        return in_array($this, [self::Acting, self::Promotion, self::Demotion], true);
    }

    public function allowsNewSalary(): bool
    {
        return $this->requiresNewSalary() || $this === self::Transfer;
    }

    /** @return array<string, string> value => label */
    public static function labels(): array
    {
        return array_column(
            array_map(fn ($case) => ['key' => $case->value, 'label' => $case->label()], self::cases()),
            'label', 'key'
        );
    }
}
