<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employment_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->string('type')->index();
            $table->string('status')->default('pending')->index();
            $table->string('reference_no')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->text('reason')->nullable();

            // Target assignment.
            $table->foreignId('to_ministry_id')->nullable()->constrained('ministries')->nullOnDelete();
            $table->foreignId('to_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('to_position_id')->nullable()->constrained('positions')->nullOnDelete();

            // New pay, for actions that change salary.
            $table->foreignId('salary_structure_id')->nullable()->constrained()->nullOnDelete();
            $table->string('currency_code', 13)->nullable();
            $table->decimal('basic_salary', 18, 4)->nullable();
            $table->unsignedTinyInteger('pay_percentage')->nullable();

            // Snapshot taken when the action is applied, used to revert temporary actions.
            $table->foreignId('from_ministry_id')->nullable()->constrained('ministries')->nullOnDelete();
            $table->foreignId('from_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('from_position_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->foreignId('from_employment_status_id')->nullable()->constrained('employment_statuses')->nullOnDelete();
            $table->foreignId('previous_compensation_id')->nullable()->constrained('employer_compensation')->nullOnDelete();

            $table->timestamp('decided_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('reverted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'effective_from']);
            $table->index(['status', 'effective_to']);
        });

        Schema::create('employment_action_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employment_action_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('step');
            $table->string('name');
            $table->string('approver_type');
            $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('manager_employer_id')->nullable()->constrained('employers')->nullOnDelete();
            $table->string('status')->default('PENDING')->index();
            $table->foreignId('action_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('action_by_employer_id')->nullable()->constrained('employers')->nullOnDelete();
            $table->timestamp('action_at')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['employment_action_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_action_approvals');
        Schema::dropIfExists('employment_actions');
    }
};
