<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_compositions', function (Blueprint $table) {
            $table->id();
            $table->string('subject_key');
            $table->date('period_month');
            $table->string('division');
            $table->decimal('task_percent', 5, 2);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['subject_key', 'period_month', 'division'], 'kpi_composition_subject_month_division');
        });
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('input_by')->default('self');
            $table->string('attachment_policy')->default('optional');
            $table->decimal('default_weight', 5, 2)->nullable();
        });
        Schema::table('task_entries', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('filled_by')->nullable()->constrained('users')->nullOnDelete();
        });
        // Keep historical checked rows intact. They are treated as pending final decisions
        // by the new workflow; only their authorised current evaluator can decide them.
    }

    public function down(): void
    {
        Schema::table('task_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('filled_by');
            $table->dropColumn('submitted_at');
        });
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn(['input_by', 'attachment_policy', 'default_weight']));
        Schema::dropIfExists('kpi_compositions');
    }
};
