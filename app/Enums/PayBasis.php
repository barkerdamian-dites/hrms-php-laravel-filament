<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PayBasis: string implements HasColor, HasLabel
{
    case Scale = 'scale';
    case Contract = 'contract';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scale => 'Salary scale',
            self::Contract => 'Contract (manual salary)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Scale => 'primary',
            self::Contract => 'gray',
        };
    }
}
