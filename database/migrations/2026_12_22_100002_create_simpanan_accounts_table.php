<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simpanan_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('karyawan_id')->unique()->constrained('karyawans')->cascadeOnDelete();
            $table->decimal('saldo_pokok', 15, 2)->default(0);
            $table->decimal('saldo_wajib', 15, 2)->default(0);
            $table->decimal('saldo_sukarela', 15, 2)->default(0);
            $table->decimal('total_penarikan', 15, 2)->default(0);
            $table->decimal('total_saldo', 15, 2)->default(0);
            $table->string('last_activity_period', 7)->nullable(); // YYYY-MM
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simpanan_accounts');
    }
};
