<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_template_items', function (Blueprint $table) {
            $table->id();
            $table->string('subject_key', 60);   // role:fo | role:manager | role:korwil | user:123
            $table->date('period_month');        // selalu tanggal 1
            $table->foreignId('field_id')->constrained('report_fields')->onDelete('cascade');
            $table->boolean('is_kpi')->default(false);

            // Override aturan master (null = ikut master field)
            $table->enum('level', ['user', 'branch'])->nullable();
            $table->enum('collect_mode', ['sum', 'latest'])->nullable();
            $table->enum('formula', ['ratio', 'cap_actual', 'threshold', 'green_count'])->nullable();
            $table->enum('direction', ['higher_better', 'lower_better'])->nullable();
            $table->string('score_division', 30)->nullable();

            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subject_key', 'period_month', 'field_id'], 'unique_template_item');
            $table->index(['subject_key', 'period_month'], 'idx_template_subject_month');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_template_items');
    }
};
