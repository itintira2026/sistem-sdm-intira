<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_courses', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('target_role');
            $table->timestamp('module_selection_deadline')->nullable();
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft');
            $table->string('owner_role');
            $table->foreignId('owner_division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['status', 'is_active'], 'el_courses_status_active_idx');
            $table->index('target_role', 'el_courses_target_role_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_courses');
    }
};
