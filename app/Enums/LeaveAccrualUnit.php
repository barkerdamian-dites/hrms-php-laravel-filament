<?php

namespace App\Enums;

enum LeaveAccrualUnit: string
{
    case DayPerMonth = 'DAY_PER_MONTH';
    case HourPerMonth = 'HOUR_PER_MONTH';
    case DayPerYear = 'DAY_PER_YEAR';
    case HourPerYear = 'HOUR_PER_YEAR';

    public function label(): string
    {
        return match ($this) {
            self::DayPerMonth => 'Day / Month',
            self::HourPerMonth => 'Hour / Month',
            self::DayPerYear => 'Day / Year',
            self::HourPerYear => 'Hour / Year',
        };
    }

    /** Whether the whole amount is given at the start of the leave year, instead of a part each month. */
    public function isUpfront(): bool
    {
        return in_array($this, [self::DayPerYear, self::HourPerYear], true);
    }

    public function isHours(): bool
    {
        return in_array($this, [self::HourPerMonth, self::HourPerYear], true);
    }

    /** The same choice of upfront or monthly, counted in hours or days. */
    public function countedIn(bool $hours): self
    {
        return $this->isUpfront() ? ($hours ? self::HourPerYear : self::DayPerYear) : ($hours ? self::HourPerMonth : self::DayPerMonth);
    }

    /** @return array<string, string> The two ways to give leave, in hours or days. */
    public static function choices(bool $hours): array
    {
        return [
            self::DayPerYear->countedIn($hours)->value => 'All at once, at the start of each year',
            self::DayPerMonth->countedIn($hours)->value => 'A part each month',
        ];
    }

    public static function labels(): array
    {
        return array_column(
            array_map(fn ($c) => ['k' => $c->value, 'l' => $c->label()], self::cases()),
            'l', 'k'
        );
    }
}
