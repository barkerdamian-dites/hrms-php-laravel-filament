<?php

use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $hrRoleId = DB::table('roles')->where('name', 'like', '%hr%')->orderBy('id')->value('id');

        $this->migrator->add('leave_approval.hr_role_id', $hrRoleId);
        $this->migrator->add('leave_approval.final_role_id', $hrRoleId);
    }
};
