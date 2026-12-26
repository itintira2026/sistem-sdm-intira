<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simpanan_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('simpanan_account_id')->constrained('simpanan_accounts')->cascadeOnDelete();
            $table->enum('type', [
                'saldo_awal',
                'setoran_payroll',
                'setoran_manual',
                'penarikan',
                'koreksi',
            ]);
            $table->unsignedTinyInteger('bulan')->nullable();
            $table->unsignedSmallInteger('tahun')->nullable();
            $table->date('tanggal');
            $table->decimal('amount_pokok', 15, 2)->default(0);
            $table->decimal('amount_wajib', 15, 2)->default(0);
            $table->decimal('amount_sukarela', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('saldo_after', 15, 2)->default(0);
            $table->foreignId('gajih_pokok_id')->nullable()->constrained('gajih_pokoks')->nullOnDelete();
            $table->foreignId('simpanan_sync_log_id')->nullable()->constrained('simpanan_sync_logs')->nullOnDelete();
            $table->foreignId('simpanan_withdrawal_id')->nullable()->constrained('simpanan_withdrawals')->nullOnDelete();
            $table->string('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('gajih_pokok_id');
            $table->index(['simpanan_account_id', 'tanggal']);
            $table->index(['tahun', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simpanan_transactions');
    }
};
