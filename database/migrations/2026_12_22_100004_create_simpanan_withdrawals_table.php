<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simpanan_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('simpanan_account_id')->constrained('simpanan_accounts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kode_pengajuan', 40)->unique();
            $table->decimal('jumlah_diajukan', 15, 2);
            $table->decimal('potong_sukarela', 15, 2)->default(0);
            $table->decimal('potong_wajib', 15, 2)->default(0);
            $table->string('no_rekening_tujuan', 60)->nullable();
            $table->text('alasan')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->text('catatan_admin')->nullable();
            $table->string('bukti_transfer')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simpanan_withdrawals');
    }
};
