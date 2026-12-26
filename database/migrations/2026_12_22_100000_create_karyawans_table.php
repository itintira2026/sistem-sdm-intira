<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('karyawans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('kode_karyawan', 50)->unique();
            $table->string('nik', 50)->nullable();
            $table->string('nama');
            $table->string('wilayah', 120)->nullable();
            $table->string('jabatan', 120)->nullable();
            $table->string('nama_bank', 60)->nullable();
            $table->string('no_rekening', 60)->nullable();
            $table->date('tanggal_masuk')->nullable();
            $table->date('tanggal_resign')->nullable();
            $table->text('alasan_resign')->nullable();
            $table->enum('status', ['AKTIF', 'NON AKTIF'])->default('AKTIF');
            $table->timestamps();

            $table->index(['status', 'wilayah']);
            $table->index('nama');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('karyawans');
    }
};
