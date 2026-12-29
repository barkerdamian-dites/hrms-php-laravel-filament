<?php

use App\Enums\ActingAllowanceRule;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('allowances.acting_rule', ActingAllowanceRule::Unchanged->value);
    }

    public function down(): void
    {
        $this->migrator->delete('allowances.acting_rule');
    }
};
