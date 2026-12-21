<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_scales', function (Blueprint $table) {
            $table->string('amount_period', 10)->default('annual')->after('currency_code');
        });
    }

    public function down(): void
    {
        Schema::table('salary_scales', function (Blueprint $table) {
            $table->dropColumn('amount_period');
        });
    }
};
