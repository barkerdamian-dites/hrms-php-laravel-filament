<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Government structure: Governor's Office → Ministries → Departments.
 *
 * "Branches" become "ministries" (data kept), every branch_id becomes ministry_id,
 * the Governor's Office is created as the root unit, and each department is
 * attached to a ministry. Departments that were shared between several branches
 * are split into one copy per ministry so employees stay inside their own ministry.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tablesWithMinistry = [
        'employers',
        'leave_policies',
        'leave_requests',
        'leave_balances',
        'leave_ledger_entries',
        'holidays',
        'attendance_devices',
        'attendance_events',
        'social_security_rules',
        'payroll_periods',
        'shifts',
    ];

    public function up(): void
    {
        Schema::rename('branches', 'ministries');

        Schema::table('ministries', function (Blueprint $table) {
            $table->boolean('is_governor_office')->default(false)->after('address');
        });

        foreach ($this->tablesWithMinistry as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->renameColumn('branch_id', 'ministry_id');
            });
        }

        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('ministry_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        $governorOfficeId = $this->createGovernorOffice();
        $this->attachDepartmentsToMinistries($governorOfficeId);
        $this->renameStoredReferences('Branch', 'Ministry');
    }

    public function down(): void
    {
        $this->renameStoredReferences('Ministry', 'Branch');

        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ministry_id');
        });

        foreach ($this->tablesWithMinistry as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->renameColumn('ministry_id', 'branch_id');
            });
        }

        Schema::table('ministries', function (Blueprint $table) {
            $table->dropColumn('is_governor_office');
        });

        Schema::rename('ministries', 'branches');
    }

    private function createGovernorOffice(): int
    {
        $now = now();

        return DB::table('ministries')->insertGetId([
            'name' => json_encode([
                'en' => "Governor's Office",
                'ckb' => 'نووسینگەی پارێزگار',
                'ar' => 'مكتب المحافظ',
            ], JSON_UNESCAPED_UNICODE),
            'is_governor_office' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function attachDepartmentsToMinistries(int $governorOfficeId): void
    {
        foreach (DB::table('departments')->get() as $department) {
            $ministryIds = DB::table('employers')
                ->where('department_id', $department->id)
                ->whereNotNull('ministry_id')
                ->groupBy('ministry_id')
                ->orderByRaw('count(*) desc')
                ->pluck('ministry_id');

            DB::table('departments')
                ->where('id', $department->id)
                ->update(['ministry_id' => $ministryIds->first() ?? $governorOfficeId]);

            foreach ($ministryIds->skip(1) as $ministryId) {
                $copyId = DB::table('departments')->insertGetId([
                    'ministry_id' => $ministryId,
                    'name' => $department->name,
                    'created_by' => $department->created_by,
                    'updated_by' => $department->updated_by,
                    'created_at' => $department->created_at,
                    'updated_at' => now(),
                ]);

                DB::table('employers')
                    ->where('department_id', $department->id)
                    ->where('ministry_id', $ministryId)
                    ->update(['department_id' => $copyId]);
            }
        }
    }

    /** Shield permission names and activity-log subjects store the old model name. */
    private function renameStoredReferences(string $from, string $to): void
    {
        $permissionsTable = config('permission.table_names.permissions', 'permissions');

        if (Schema::hasTable($permissionsTable)) {
            foreach (DB::table($permissionsTable)->where('name', 'like', "%:{$from}")->get(['id', 'name']) as $permission) {
                DB::table($permissionsTable)
                    ->where('id', $permission->id)
                    ->update(['name' => substr($permission->name, 0, -strlen($from)).$to]);
            }
        }

        if (Schema::hasTable('activity_log')) {
            DB::table('activity_log')->where('subject_type', "App\\Models\\{$from}")->update(['subject_type' => "App\\Models\\{$to}"]);
        }
    }
};
