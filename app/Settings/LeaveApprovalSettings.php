<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class LeaveApprovalSettings extends Settings
{
    /** Role that approves leave when nobody in the employee's chain can give the top approval (e.g. a vacant head). */
    public ?int $fallback_role_id = null;

    public static function group(): string
    {
        return 'leave_approval';
    }
}
