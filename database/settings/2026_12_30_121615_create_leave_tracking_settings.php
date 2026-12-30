<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $firstDates = collect(['leave_ledger_entries' => 'occurred_on', 'leave_requests' => 'start_at'])
            ->map(fn (string $column, string $table): ?string => Schema::hasTable($table) ? DB::table($table)->min($column) : null)
            ->filter()
            ->map(fn (string $date): string => Carbon::parse($date)->toDateString());

        $this->migrator->add('leave_tracking.since', $firstDates->push(Carbon::today()->toDateString())->min());
    }

    public function down(): void
    {
        $this->migrator->delete('leave_tracking.since');
    }
};
