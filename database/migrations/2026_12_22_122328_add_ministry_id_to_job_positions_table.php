<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_positions', function (Blueprint $table) {
            $table->foreignId('ministry_id')->nullable()->after('slug')->constrained()->nullOnDelete();
        });

        DB::table('job_positions')->whereNotNull('department_id')->update([
            'ministry_id' => DB::raw('(select ministry_id from departments where departments.id = job_positions.department_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('job_positions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ministry_id');
        });
    }
};
