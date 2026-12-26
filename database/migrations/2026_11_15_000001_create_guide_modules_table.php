<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guide_modules', function (Blueprint $table) {
            $table->id();
            $table->string('role', 24)->unique();
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('version', 24)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        // Fixed slots also give concurrent replacements a stable row to lock.
        foreach (['fo', 'am', 'korwil', 'staff', 'kadiv', 'direktur', 'ketua', 'owner', 'superadmin'] as $role) {
            DB::table('guide_modules')->insert(['role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_modules');
    }
};
