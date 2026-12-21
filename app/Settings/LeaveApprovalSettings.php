<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class LeaveApprovalSettings extends Settings
{
    /** Role whose members decide the HR step of a leave request. */
    public ?int $hr_role_id = null;

    /** Role whose members give final approval to a leave request. */
    public ?int $final_role_id = null;

    public static function group(): string
    {
        return 'leave_approval';
    }
}
