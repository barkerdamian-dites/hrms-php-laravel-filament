<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Selfies are not allowed as proof of attendance: delete any that were stored and the column that held them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Storage::disk('public')->deleteDirectory('attendance-selfies');

        if (Schema::hasColumn('attendance_events', 'selfie_path')) {
            Schema::table('attendance_events', function (Blueprint $table) {
                $table->dropColumn('selfie_path');
            });
        }
    }

    /** Deliberately one-way: selfies are never brought back. */
    public function down(): void {}
};
