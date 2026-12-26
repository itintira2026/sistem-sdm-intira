<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('e_learning_questions')->cascadeOnDelete();
            $table->text('option_text');
            $table->boolean('is_correct')->default(false);
            $table->timestamps();

            $table->index('question_id', 'el_q_options_question_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_question_options');
    }
};
