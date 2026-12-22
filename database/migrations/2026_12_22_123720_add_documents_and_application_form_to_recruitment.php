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
            // An advert can be typed, uploaded as documents, or both.
            $table->longText('description')->nullable()->change();
            $table->json('advert_files')->nullable()->after('requirements');
            $table->json('advert_file_names')->nullable()->after('advert_files');
            $table->boolean('has_application_form')->default(false)->after('advert_file_names');
            $table->json('application_questions')->nullable()->after('has_application_form');
        });

        Schema::table('applicants', function (Blueprint $table) {
            $table->json('form_answers')->nullable()->after('cover_letter');
        });
    }

    public function down(): void
    {
        Schema::table('applicants', function (Blueprint $table) {
            $table->dropColumn('form_answers');
        });

        DB::table('job_positions')->whereNull('description')->update(['description' => '']);

        Schema::table('job_positions', function (Blueprint $table) {
            $table->dropColumn(['advert_files', 'advert_file_names', 'has_application_form', 'application_questions']);
            $table->longText('description')->nullable(false)->change();
        });
    }
};
