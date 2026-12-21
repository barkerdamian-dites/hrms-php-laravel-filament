<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Positions carry access roles and a pay template, employees can be linked to their login,
 * and an acting appointment records whose duties it covers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->foreignId('salary_structure_id')->nullable()->after('default_salary_grade')->constrained()->nullOnDelete();
        });

        Schema::create('position_role', function (Blueprint $table) {
            $table->foreignId('position_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['position_id', 'role_id']);
        });

        // Roles a login holds only because of a position its employee holds or is acting in.
        Schema::create('position_role_grants', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::table('employers', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
        });

        Schema::table('employment_actions', function (Blueprint $table) {
            $table->foreignId('acting_for_employer_id')->nullable()->after('to_position_id')->constrained('employers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employment_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('acting_for_employer_id');
        });

        Schema::table('employers', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::dropIfExists('position_role_grants');
        Schema::dropIfExists('position_role');

        Schema::table('positions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('salary_structure_id');
        });
    }
};
