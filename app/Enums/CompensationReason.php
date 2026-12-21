<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CompensationReason: string implements HasColor, HasLabel
{
    case Manual = 'manual';
    case Placement = 'placement';
    case Increment = 'increment';
    case ScaleRevision = 'scale_revision';
    case EmploymentAction = 'employment_action';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Manual entry',
            self::Placement => 'Scale placement',
            self::Increment => 'Yearly increment',
            self::ScaleRevision => 'Scale revision',
            self::EmploymentAction => 'Employment action',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Increment => 'success',
            self::ScaleRevision => 'info',
            self::EmploymentAction => 'warning',
            default => 'gray',
        };
    }
}
