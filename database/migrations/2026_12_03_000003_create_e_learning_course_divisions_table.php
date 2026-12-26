<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_course_divisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('e_learning_courses')->cascadeOnDelete();
            $table->foreignId('division_id')->constrained('divisions')->cascadeOnDelete();
            $table->boolean('is_completed')->default(false);
            $table->foreignId('completed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'division_id'], 'el_course_divisions_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_course_divisions');
    }
};
