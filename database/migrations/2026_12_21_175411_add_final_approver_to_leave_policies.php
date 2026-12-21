<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each leave policy says who gives final approval after the employee's own approval chain:
 * nobody further (the chain stops at the head of the unit), anyone with a role (e.g. HR), or a position
 * (e.g. Permanent Secretary of the employee's ministry, or a post in a named unit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_policies', function (Blueprint $table) {
            $table->string('final_approver')->default('role')->after('requires_approval');
            $table->foreignId('final_role_id')->nullable()->after('final_approver')->constrained('roles')->nullOnDelete();
            $table->foreignId('final_position_id')->nullable()->after('final_role_id')->constrained('positions')->nullOnDelete();
            $table->foreignId('final_ministry_id')->nullable()->after('final_position_id')->constrained('ministries')->nullOnDelete();
            $table->foreignId('final_department_id')->nullable()->after('final_ministry_id')->constrained('departments')->nullOnDelete();
        });

        // Keep today's behaviour: the final approver role from Leave Approval settings.
        $payload = DB::table('settings')->where('group', 'leave_approval')->whereIn('name', ['final_role_id', 'hr_role_id'])->pluck('payload', 'name');
        $roleId = json_decode($payload['final_role_id'] ?? 'null') ?? json_decode($payload['hr_role_id'] ?? 'null');

        DB::table('leave_policies')->update($roleId ? ['final_role_id' => $roleId] : ['final_approver' => 'unit_head']);
    }

    public function down(): void
    {
        Schema::table('leave_policies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('final_department_id');
            $table->dropConstrainedForeignId('final_ministry_id');
            $table->dropConstrainedForeignId('final_position_id');
            $table->dropConstrainedForeignId('final_role_id');
            $table->dropColumn('final_approver');
        });
    }
};
