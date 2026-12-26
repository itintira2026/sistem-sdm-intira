<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_targets', function (Blueprint $table) {
            $table->id();
            $table->date('period_month');                       // selalu tanggal 1
            $table->foreignId('field_id')->constrained('report_fields')->onDelete('cascade');
            $table->enum('subject_type', ['user', 'branch']);
            $table->unsignedBigInteger('subject_id');           // users.id atau branches.id

            // target / ambang / flag hijau (1 = ya, 0 = tidak) disimpan di 'target'
            $table->decimal('target', 15, 2)->nullable();
            $table->decimal('actual', 15, 2)->nullable();       // realisasi (rumus cap_actual)

            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();

            $table->unique(['period_month', 'field_id', 'subject_type', 'subject_id'], 'unique_report_target');
            $table->index(['period_month', 'subject_type', 'subject_id'], 'idx_target_subject');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_targets');
    }
};
