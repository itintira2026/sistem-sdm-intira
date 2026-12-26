<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_learning_modules', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->enum('content_type', ['youtube', 'pdf', 'canva', 'zoom', 'assessment_only']);
            $table->text('content_url')->nullable();
            $table->string('file_path')->nullable();
            $table->string('zoom_passcode')->nullable();
            $table->unsignedInteger('min_duration_seconds')->default(30);
            $table->unsignedInteger('youtube_duration_seconds')->nullable();
            $table->boolean('is_public_library')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->string('owner_role');
            $table->foreignId('owner_division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'owner_division_id'], 'el_modules_active_owner_div_idx');
            $table->index(['is_active', 'is_public_library'], 'el_modules_active_public_idx');
            $table->index('division_id', 'el_modules_division_idx');
            $table->index('content_type', 'el_modules_content_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_learning_modules');
    }
};
