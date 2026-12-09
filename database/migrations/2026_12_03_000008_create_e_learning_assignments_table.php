<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('participant_name_snapshot');
            $table->string('participant_role_snapshot');
            $table->string('participant_branch_snapshot')->nullable();
            $table->foreignId('parent_assignment_id')->nullable()->constrained('e_learning_assignments')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_assignment_key')->default(0);
            $table->string('assignable_type');
            $table->unsignedBigInteger('assignable_id');
            $table->unsignedSmallInteger('assignment_sequence')->default(1);
            $table->unsignedInteger('module_version')->default(1);
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assigned_by_name_snapshot')->nullable();
            $table->string('assigned_by_role');
            $table->foreignId('assigned_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamp('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->enum('status', [
                'assigned',
                'pre_test_pending',
                'in_progress',
                'post_test_pending',
                'waiting_essay_review',
                'remedial',
                'passed',
                'failed',
            ])->default('assigned');
            $table->unsignedInteger('watched_seconds')->default(0);
            $table->unsignedInteger('max_watched_seconds')->default(0);
            $table->timestamp('material_opened_at')->nullable();
            $table->decimal('pre_test_score', 5, 2)->nullable();
            $table->decimal('pg_score', 5, 2)->nullable();
            $table->decimal('essay_score', 5, 2)->nullable();
            $table->decimal('final_score', 5, 2)->nullable();
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedTinyInteger('reset_count')->default(0);
            $table->foreignId('last_reset_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_reset_at')->nullable();
            $table->string('certificate_code')->unique()->nullable();
            $table->timestamps();

            $table->unique(
                ['user_id', 'parent_assignment_key', 'assignable_type', 'assignable_id', 'assignment_sequence'],
                'el_assign_context_seq_unique'
            );
            $table->index(['assignable_type', 'assignable_id'], 'el_assign_assignable_idx');
            $table->index(['user_id', 'status'], 'el_assign_user_status_idx');
            $table->index('parent_assignment_id', 'el_assign_parent_idx');
            $table->index('assigned_branch_id', 'el_assign_branch_idx');
            $table->index('due_date', 'el_assign_due_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_assignments');
    }
};
