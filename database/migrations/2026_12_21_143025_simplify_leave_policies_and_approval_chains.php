<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leave policies apply across government (a ministry is optional), a policy only says whether leave
 * needs approval, each employee can have their own approval chain, and approval steps can point
 * at a position, a person or a role.
 */
return new class extends Migration
{
    /** Settings that make two policies for the same leave type different. */
    private const SETTINGS = [
        'accrual_enabled', 'accrual_rate', 'accrual_unit', 'accrual_start_rule', 'accrual_start_month_day',
        'annual_cap', 'carryover_enabled', 'carryover_cap', 'carryover_expiry_date',
        'allow_hourly', 'allow_half_day', 'min_request_unit_minutes',
    ];

    public function up(): void
    {
        Schema::table('leave_policies', function (Blueprint $table) {
            $table->foreignId('ministry_id')->nullable()->change();
            $table->boolean('requires_approval')->default(true)->after('min_request_unit_minutes');
        });

        DB::table('leave_policies')->update([
            'requires_approval' => DB::raw('CASE WHEN requires_manager_approval OR requires_hr_approval OR requires_final_approval THEN 1 ELSE 0 END'),
        ]);

        $this->makeGovernmentWide();

        Schema::table('leave_policies', function (Blueprint $table) {
            $table->dropColumn(['requires_manager_approval', 'requires_hr_approval', 'requires_final_approval']);
        });

        Schema::table('employers', function (Blueprint $table) {
            $table->json('leave_approval_chain')->nullable();
        });

        Schema::table('leave_request_approvals', function (Blueprint $table) {
            $table->string('name')->nullable()->after('step');
            $table->string('approver_type')->nullable()->after('role');
            $table->foreignId('position_id')->nullable()->after('approver_type')->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->after('position_id')->constrained()->nullOnDelete();
            $table->foreignId('ministry_id')->nullable()->after('department_id')->constrained()->nullOnDelete();
            $table->foreignId('role_id')->nullable()->after('ministry_id')->constrained('roles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leave_request_approvals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropConstrainedForeignId('ministry_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('position_id');
            $table->dropColumn(['name', 'approver_type']);
        });

        Schema::table('employers', function (Blueprint $table) {
            $table->dropColumn('leave_approval_chain');
        });

        Schema::table('leave_policies', function (Blueprint $table) {
            $table->boolean('requires_manager_approval')->default(true);
            $table->boolean('requires_hr_approval')->default(true);
            $table->boolean('requires_final_approval')->default(true);
            $table->dropColumn('requires_approval');
        });
    }

    /**
     * Keep the first policy of each leave type for all of government. Ministry copies with the same settings
     * are merged into it; a ministry keeps its own policy only where its settings differ.
     */
    private function makeGovernmentWide(): void
    {
        $policies = DB::table('leave_policies')->orderBy('id')->get()->groupBy('leave_type_id');

        foreach ($policies as $sameType) {
            $kept = $sameType->first();
            DB::table('leave_policies')->where('id', $kept->id)->update(['ministry_id' => null]);

            foreach ($sameType->skip(1) as $policy) {
                $same = collect(self::SETTINGS)->every(fn (string $column): bool => (string) $policy->{$column} === (string) $kept->{$column})
                    && (bool) $policy->requires_approval === (bool) $kept->requires_approval;

                if ($same) {
                    DB::table('leave_requests')->where('policy_id', $policy->id)->update(['policy_id' => $kept->id]);
                    DB::table('leave_policies')->where('id', $policy->id)->delete();
                }
            }
        }
    }
};
