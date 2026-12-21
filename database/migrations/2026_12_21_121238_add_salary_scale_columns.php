<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->string('default_salary_grade', 20)->nullable();
        });

        Schema::table('employers', function (Blueprint $table) {
            $table->string('pay_basis', 20)->default('contract');
            $table->string('salary_grade', 20)->nullable();
            $table->unsignedTinyInteger('salary_step')->nullable();
            $table->unsignedTinyInteger('increment_month')->nullable();
            $table->date('last_increment_on')->nullable();
        });

        Schema::table('employer_compensation', function (Blueprint $table) {
            $table->foreignId('salary_scale_id')->nullable()->constrained('salary_scales')->nullOnDelete();
            $table->string('salary_grade', 20)->nullable();
            $table->unsignedTinyInteger('salary_step')->nullable();
            $table->string('change_reason', 30)->nullable();
        });

        Schema::table('employment_actions', function (Blueprint $table) {
            $table->string('salary_grade', 20)->nullable();
            $table->unsignedTinyInteger('salary_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employment_actions', function (Blueprint $table) {
            $table->dropColumn(['salary_grade', 'salary_step']);
        });

        Schema::table('employer_compensation', function (Blueprint $table) {
            $table->dropConstrainedForeignId('salary_scale_id');
            $table->dropColumn(['salary_grade', 'salary_step', 'change_reason']);
        });

        Schema::table('employers', function (Blueprint $table) {
            $table->dropColumn(['pay_basis', 'salary_grade', 'salary_step', 'increment_month', 'last_increment_on']);
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('default_salary_grade');
        });
    }
};
