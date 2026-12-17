<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EmploymentActionStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Scheduled = 'scheduled';
    case InEffect = 'in_effect';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting Approval',
            self::Scheduled => 'Approved · Scheduled',
            self::InEffect => 'In Effect',
            self::Completed => 'Completed',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Scheduled => 'info',
            self::InEffect => 'primary',
            self::Completed => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::Scheduled, self::InEffect], true);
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
