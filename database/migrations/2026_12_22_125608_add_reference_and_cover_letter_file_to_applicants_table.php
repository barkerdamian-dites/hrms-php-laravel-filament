<?php

use App\Models\Applicant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applicants', function (Blueprint $table) {
            $table->string('reference', 20)->nullable()->unique()->after('id');
            $table->string('cover_letter_path')->nullable()->after('cover_letter');
        });

        DB::table('applicants')->orderBy('id')->pluck('id')->each(
            fn (int $id) => DB::table('applicants')->where('id', $id)->update(['reference' => Applicant::newReference()]),
        );
    }

    public function down(): void
    {
        Schema::table('applicants', function (Blueprint $table) {
            $table->dropUnique(['reference']);
            $table->dropColumn(['reference', 'cover_letter_path']);
        });
    }
};
