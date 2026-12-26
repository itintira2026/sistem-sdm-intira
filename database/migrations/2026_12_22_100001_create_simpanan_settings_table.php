<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simpanan_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('nominal_pokok', 15, 2)->default(15000);
            $table->decimal('nominal_wajib', 15, 2)->default(2500);
            $table->boolean('tahan_simpanan_pokok')->default(true);
            $table->string('nomor_akta')->nullable();
            $table->date('berlaku_mulai')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('simpanan_settings')->insert([
            'nominal_pokok' => 15000,
            'nominal_wajib' => 2500,
            'tahan_simpanan_pokok' => true,
            'nomor_akta' => 'Default Awal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('simpanan_settings');
    }
};
