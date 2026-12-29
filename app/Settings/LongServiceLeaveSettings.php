<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Extra annual leave for employees with long unbroken service, across all of Government.
 */
class LongServiceLeaveSettings extends Settings
{
    /** Full years in the current employment, counted from the hiring date. */
    public int $years = 10;

    /** Extra days each leave year; 0 turns the rule off. */
    public float $extra_days = 5;

    public static function group(): string
    {
        return 'long_service_leave';
    }

    public function summary(): string
    {
        return $this->extra_days > 0
            ? '+'.$this->extra_days.' '.($this->extra_days === 1.0 ? 'day' : 'days').' after '.$this->years.' '.($this->years === 1 ? 'year' : 'years')
            : 'off';
    }
}
