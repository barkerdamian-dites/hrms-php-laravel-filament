<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hiring_workflows', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('ministry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->json('steps');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('job_positions', function (Blueprint $table) {
            $table->foreignId('hiring_workflow_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('applicants', function (Blueprint $table) {
            $table->text('rejection_reason')->nullable();
        });

        Schema::create('applicant_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('step');
            $table->string('name');
            // What the applicant's status becomes while this stage is waiting.
            $table->string('applicant_status');
            $table->string('approver_type');
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ministry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('status')->default('PENDING')->index();
            $table->foreignId('action_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('action_by_employer_id')->nullable()->constrained('employers')->nullOnDelete();
            $table->timestamp('action_at')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['applicant_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applicant_approvals');
        Schema::table('applicants', fn (Blueprint $table) => $table->dropColumn('rejection_reason'));
        Schema::table('job_positions', fn (Blueprint $table) => $table->dropConstrainedForeignId('hiring_workflow_id'));
        Schema::dropIfExists('hiring_workflows');
    }
};
