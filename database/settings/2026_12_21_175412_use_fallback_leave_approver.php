<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * The final approver now belongs to each leave policy. What remains here is the fallback: who approves when
 * nobody in the employee's chain can.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->rename('leave_approval.hr_role_id', 'leave_approval.fallback_role_id');
        $this->migrator->delete('leave_approval.final_role_id');
    }

    public function down(): void
    {
        $this->migrator->rename('leave_approval.fallback_role_id', 'leave_approval.hr_role_id');
        $this->migrator->add('leave_approval.final_role_id', null);
    }
};
