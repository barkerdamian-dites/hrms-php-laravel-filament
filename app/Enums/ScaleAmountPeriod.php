<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ScaleAmountPeriod: string implements HasLabel
{
    case Annual = 'annual';
    case Monthly = 'monthly';

    public function getLabel(): string
    {
        return match ($this) {
            self::Annual => 'Annual salaries',
            self::Monthly => 'Monthly salaries',
        };
    }

    /** The monthly basic salary for an amount written in this period. */
    public function toMonthly(float $amount): float
    {
        return $this === self::Annual ? round($amount / 12, 2) : $amount;
    }
}
