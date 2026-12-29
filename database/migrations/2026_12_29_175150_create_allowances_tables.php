<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allowances', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->string('icon')->default('other');
            $table->string('calculation_type');
            $table->decimal('value', 15, 4);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('position_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('position_id')->constrained()->cascadeOnDelete();
            $table->foreignId('allowance_id')->constrained()->restrictOnDelete();
            $table->string('calculation_type');
            $table->decimal('value', 15, 4);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['position_id', 'allowance_id']);
        });

        // Only where an employee differs from their position: a different amount, an extra allowance, or one turned off.
        Schema::create('employer_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained('employers')->cascadeOnDelete();
            $table->foreignId('allowance_id')->constrained()->restrictOnDelete();
            $table->boolean('is_excluded')->default(false);
            $table->string('calculation_type')->nullable();
            $table->decimal('value', 15, 4)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employer_id', 'allowance_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employer_allowances');
        Schema::dropIfExists('position_allowances');
        Schema::dropIfExists('allowances');
    }
};
