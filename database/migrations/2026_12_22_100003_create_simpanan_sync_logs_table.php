<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simpanan_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('bulan'); // 1-12
            $table->unsignedSmallInteger('tahun');
            $table->string('periode_status', 7); // YYYY-MM
            $table->unsignedInteger('jumlah_karyawan')->default(0);
            $table->decimal('total_setoran', 15, 2)->default(0);
            $table->decimal('nominal_pokok_used', 15, 2)->default(15000);
            $table->decimal('nominal_wajib_used', 15, 2)->default(2500);
            $table->foreignId('synced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['tahun', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simpanan_sync_logs');
    }
};
