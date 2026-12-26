<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_result_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('period_month');
            $table->string('role', 20);                       // fo | manager | korwil
            $table->unsignedBigInteger('user_id');            // tanpa FK, riwayat tetap ada walau user dihapus
            $table->string('user_name');
            $table->string('username');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->text('branch_label')->nullable();
            $table->text('am_label')->nullable();
            $table->text('korwil_label')->nullable();
            $table->unsignedInteger('fo_count')->default(0);
            $table->decimal('total_percent', 5, 1)->nullable();
            $table->json('payload');
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at');
            $table->timestamps();

            $table->unique(['period_month', 'role', 'user_id'], 'unique_kpi_snapshot');
            $table->index(['period_month', 'role', 'branch_id'], 'idx_kpi_snapshot_filter');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_result_snapshots');
    }
};
