<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('long_service_leave.years', 10);
        $this->migrator->add('long_service_leave.extra_days', 5);
    }

    public function down(): void
    {
        $this->migrator->delete('long_service_leave.years');
        $this->migrator->delete('long_service_leave.extra_days');
    }
};
