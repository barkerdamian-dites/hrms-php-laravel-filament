<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->string('employee_number', 50)->nullable()->unique();
            $table->string('file_reference', 100)->nullable()->index();
            $table->string('career_stream', 2)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->dropUnique(['employee_number']);
            $table->dropIndex(['file_reference']);
            $table->dropIndex(['career_stream']);
            $table->dropColumn(['employee_number', 'file_reference', 'career_stream']);
        });
    }
};
