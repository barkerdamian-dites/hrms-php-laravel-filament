<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * When leave started being recorded in GovHR. Leave years that ended before then are unknown, so nothing is carried
 * over from them.
 */
class LeaveTrackingSettings extends Settings
{
    /** Y-m-d */
    public string $since;

    public static function group(): string
    {
        return 'leave_tracking';
    }
}
