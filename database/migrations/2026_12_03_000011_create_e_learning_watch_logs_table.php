<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_watch_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('e_learning_assignments')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->boolean('is_completed_session')->default(false);
            $table->timestamps();

            $table->index(['assignment_id', 'started_at'], 'el_watch_logs_assign_start_idx');
            $table->index(['assignment_id', 'is_completed_session'], 'el_watch_logs_assign_comp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_watch_logs');
    }
};
