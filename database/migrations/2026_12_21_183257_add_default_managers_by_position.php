<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A position names the position it reports to (e.g. Deputy Director → Director), which gives each employee a
 * default manager: whoever holds that position in their department or ministry. An employee's manager can still
 * be chosen by hand, which stops it following the default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->foreignId('reports_to_position_id')->nullable()->after('salary_structure_id')->constrained('positions')->nullOnDelete();
        });

        Schema::table('employers', function (Blueprint $table) {
            $table->boolean('manager_set_manually')->default(false)->after('manager_id');
        });
    }

    public function down(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->dropColumn('manager_set_manually');
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reports_to_position_id');
        });
    }
};
