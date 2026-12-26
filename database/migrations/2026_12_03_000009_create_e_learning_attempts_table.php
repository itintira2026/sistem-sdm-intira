<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('e_learning_assignments')->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained('e_learning_assessments')->restrictOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->decimal('pg_score', 5, 2)->nullable();
            $table->decimal('essay_score', 5, 2)->nullable();
            $table->decimal('total_score', 5, 2)->nullable();
            $table->enum('status', [
                'in_progress',
                'waiting_review',
                'completed',
                'passed',
                'failed',
            ])->default('in_progress');
            $table->foreignId('graded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();

            $table->index(['assignment_id', 'assessment_id', 'attempt_number'], 'el_attempts_assign_assess_idx');
            $table->index('status', 'el_attempts_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_attempts');
    }
};
