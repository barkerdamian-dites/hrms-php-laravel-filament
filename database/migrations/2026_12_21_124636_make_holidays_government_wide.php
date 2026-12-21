<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Holidays apply to every government worker: one row per date, no ministry,
 * and no "working day override" (a day that is not a holiday is simply not listed).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('holidays')->where('is_working_day_override', true)->delete();

        $keep = DB::table('holidays')->selectRaw('MIN(id)')->groupBy('date');
        DB::table('holidays')->whereNotIn('id', $keep)->delete();

        Schema::table('holidays', function (Blueprint $table) {
            foreach (['holidays_branch_id_date_unique', 'holidays_ministry_id_date_unique'] as $index) {
                if (Schema::hasIndex('holidays', $index)) {
                    $table->dropUnique($index);
                }
            }
        });

        Schema::table('holidays', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ministry_id');
            $table->dropColumn('is_working_day_override');
        });

        Schema::table('holidays', function (Blueprint $table) {
            $table->dropIndex('holidays_date_index');
            $table->unique('date');
        });
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropUnique(['date']);
            $table->index('date');
            $table->foreignId('ministry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('is_working_day_override')->default(false);
        });
    }
};
