<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hiring_workflows', function (Blueprint $table) {
            // Names of the documents a shortlisted applicant must hand in before they can be accepted.
            $table->json('required_documents')->nullable();
        });

        Schema::table('applicant_approvals', function (Blueprint $table) {
            $table->boolean('is_shortlisted')->default(false);
        });

        Schema::table('applicants', function (Blueprint $table) {
            $table->json('required_documents')->nullable();
            $table->timestamp('details_requested_at')->nullable();
            $table->timestamp('details_submitted_at')->nullable();
            // Encrypted, so not a JSON column.
            $table->text('personal_details')->nullable();
        });

        Schema::create('applicant_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('path');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['applicant_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applicant_documents');
        Schema::table('applicants', fn (Blueprint $table) => $table->dropColumn(['required_documents', 'details_requested_at', 'details_submitted_at', 'personal_details']));
        Schema::table('applicant_approvals', fn (Blueprint $table) => $table->dropColumn('is_shortlisted'));
        Schema::table('hiring_workflows', fn (Blueprint $table) => $table->dropColumn('required_documents'));
    }
};
