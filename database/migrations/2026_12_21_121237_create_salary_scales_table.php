<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_scales', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('currency_code', 13)->default('USD');
            $table->date('effective_from');
            $table->unsignedTinyInteger('max_step')->default(9);
            $table->foreignId('salary_structure_id')->nullable()->constrained('salary_structures')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('effective_from');
        });

        Schema::create('salary_scale_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_scale_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 20);
            $table->unsignedTinyInteger('step');
            $table->decimal('amount', 18, 4);
            $table->timestamps();

            $table->unique(['salary_scale_id', 'grade', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_scale_points');
        Schema::dropIfExists('salary_scales');
    }
};
