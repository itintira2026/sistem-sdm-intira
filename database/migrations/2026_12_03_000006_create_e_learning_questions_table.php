<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained('e_learning_assessments')->cascadeOnDelete();
            $table->enum('question_type', ['multiple_choice', 'essay', 'file_upload']);
            $table->text('question_text');
            $table->unsignedSmallInteger('points')->default(10);
            $table->text('grading_guide')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['assessment_id', 'is_active', 'sort_order'], 'el_questions_assess_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_questions');
    }
};
