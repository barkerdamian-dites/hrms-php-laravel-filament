<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class SalaryProgressionSettings extends Settings
{
    /** While true, no yearly step increments are applied. */
    public bool $progression_frozen = false;

    /** Month (1–12) employees move up a step when they have no month of their own. */
    public int $default_increment_month = 1;

    /** @var array<int, int> Employment statuses that are passed over for increments. */
    public array $skip_employment_status_ids = [];

    /** Hold increments for employees with an acting appointment in effect. */
    public bool $skip_acting = false;

    public static function group(): string
    {
        return 'salary_progression';
    }
}
