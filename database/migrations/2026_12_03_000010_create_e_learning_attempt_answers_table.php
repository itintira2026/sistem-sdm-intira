<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('e_learning_attempts')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('e_learning_questions')->restrictOnDelete();
            $table->foreignId('selected_option_id')->nullable()->constrained('e_learning_question_options')->nullOnDelete();
            $table->text('essay_answer')->nullable();
            $table->string('file_path')->nullable();
            $table->decimal('earned_points', 5, 2)->nullable();
            $table->text('grader_note')->nullable();
            $table->timestamps();

            $table->index(['attempt_id', 'question_id'], 'el_answers_attempt_question_idx');
            $table->index('question_id', 'el_answers_question_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_attempt_answers');
    }
};
