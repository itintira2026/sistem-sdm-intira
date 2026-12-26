<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('module_id')->constrained('e_learning_modules')->cascadeOnDelete();
            $table->enum('type', ['pre_test', 'post_test']);
            $table->unsignedTinyInteger('passing_grade')->nullable()->default(80);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->unsignedSmallInteger('time_limit_minutes')->nullable();
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_options')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['module_id', 'type'], 'el_assessments_mod_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_assessments');
    }
};
