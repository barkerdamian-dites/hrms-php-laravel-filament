<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, string> Tables with a role approver => the column saying whose. */
    private const COLUMNS = [
        'approval_workflow_steps' => 'role_scope',
        'employment_action_approvals' => 'role_scope',
        'leave_request_approvals' => 'role_scope',
        'applicant_approvals' => 'role_scope',
        'leave_policies' => 'final_role_scope',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string($column)->default('anyone'));
        }

        // The ministry and department the role holder must be in, as they were when the action was submitted.
        Schema::table('employment_action_approvals', function (Blueprint $table) {
            $table->foreignId('ministry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employment_action_approvals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('ministry_id');
        });

        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
        }
    }
};
