<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('report_date');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->text('keterangan')->nullable();
            $table->timestamp('saved_at')->nullable();
            $table->foreignId('last_edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'report_date'], 'unique_role_daily_user_date');
            $table->index('report_date', 'idx_role_daily_date');
        });

        Schema::create('role_daily_report_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_daily_report_id')->constrained('role_daily_reports')->cascadeOnDelete();
            $table->foreignId('field_id')->constrained('report_fields')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            // 0 = tanpa cabang. Dipakai di unique karena MySQL mengizinkan banyak NULL.
            $table->unsignedBigInteger('branch_key')->default(0);
            $table->decimal('value_number', 15, 2)->nullable();
            $table->boolean('value_boolean')->nullable();
            $table->text('value_text')->nullable();
            $table->timestamps();

            $table->unique(['role_daily_report_id', 'field_id', 'branch_key'], 'unique_role_daily_entry');
            $table->index('field_id', 'idx_role_daily_entry_field');
        });

        Schema::create('role_daily_report_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_daily_report_id')->constrained('role_daily_reports')->cascadeOnDelete();
            $table->foreignId('field_id')->constrained('report_fields')->cascadeOnDelete();
            $table->string('disk', 20)->default('local');
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['role_daily_report_id', 'field_id'], 'idx_role_daily_att');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_daily_report_attachments');
        Schema::dropIfExists('role_daily_report_entries');
        Schema::dropIfExists('role_daily_reports');
    }
};
