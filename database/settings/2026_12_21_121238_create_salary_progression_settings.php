<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('salary_progression.progression_frozen', false);
        $this->migrator->add('salary_progression.default_increment_month', 1);
        $this->migrator->add('salary_progression.skip_employment_status_ids', []);
        $this->migrator->add('salary_progression.skip_acting', false);
    }
};
