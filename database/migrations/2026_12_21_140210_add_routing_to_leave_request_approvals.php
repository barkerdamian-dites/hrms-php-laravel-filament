<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leave approval steps know which manager they wait on, and record when a manager decided in the employee portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_request_approvals', function (Blueprint $table) {
            $table->foreignId('manager_employer_id')->nullable()->after('assigned_to_user_id')->constrained('employers')->nullOnDelete();
            $table->foreignId('action_by_employer_id')->nullable()->after('action_by_user_id')->constrained('employers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leave_request_approvals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('action_by_employer_id');
            $table->dropConstrainedForeignId('manager_employer_id');
        });
    }
};
