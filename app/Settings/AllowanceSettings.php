<?php

namespace App\Settings;

use App\Enums\ActingAllowanceRule;
use Spatie\LaravelSettings\Settings;
use Spatie\LaravelSettings\SettingsCasts\EnumCast;

class AllowanceSettings extends Settings
{
    /** Applies to everyone acting in another position, across all of Government. */
    public ActingAllowanceRule $acting_rule = ActingAllowanceRule::Unchanged;

    public static function group(): string
    {
        return 'allowances';
    }

    /** @return array<string, EnumCast> */
    public static function casts(): array
    {
        return ['acting_rule' => new EnumCast(ActingAllowanceRule::class)];
    }
}
