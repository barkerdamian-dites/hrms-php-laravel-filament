<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Units sit under departments and may have a head, who reports to the head of the department. Everything that can
 * name a department (employees, job openings, approval steps, transfers) can now also name a unit in it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            $table->foreignId('head_employer_id')->nullable()->constrained('employers')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Empty means the head is worked out from the reporting lines.
        Schema::table('departments', function (Blueprint $table): void {
            $table->foreignId('head_employer_id')->nullable()->constrained('employers')->nullOnDelete();
        });

        foreach (['employers', 'job_positions', 'leave_request_approvals', 'applicant_approvals'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('unit_id')->nullable()->after('department_id')->constrained()->nullOnDelete();
            });
        }

        Schema::table('leave_policies', function (Blueprint $table): void {
            $table->foreignId('final_unit_id')->nullable()->after('final_department_id')->constrained('units')->nullOnDelete();
        });

        Schema::table('employment_actions', function (Blueprint $table): void {
            $table->foreignId('to_unit_id')->nullable()->after('to_department_id')->constrained('units')->nullOnDelete();
            $table->foreignId('from_unit_id')->nullable()->after('from_department_id')->constrained('units')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employment_actions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('to_unit_id');
            $table->dropConstrainedForeignId('from_unit_id');
        });

        Schema::table('leave_policies', fn (Blueprint $table) => $table->dropConstrainedForeignId('final_unit_id'));

        foreach (['employers', 'job_positions', 'leave_request_approvals', 'applicant_approvals'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('unit_id'));
        }

        Schema::table('departments', fn (Blueprint $table) => $table->dropConstrainedForeignId('head_employer_id'));
        Schema::dropIfExists('units');
    }
};
