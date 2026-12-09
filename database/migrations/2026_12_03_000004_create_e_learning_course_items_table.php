<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_course_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('e_learning_courses')->cascadeOnDelete();
            $table->foreignId('module_id')->constrained('e_learning_modules')->restrictOnDelete();
            $table->unsignedInteger('locked_module_version')->nullable();
            $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();

            $table->unique(['course_id', 'module_id'], 'el_course_items_unique');
            $table->index(['course_id', 'division_id', 'sort_order'], 'el_course_items_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_course_items');
    }
};
