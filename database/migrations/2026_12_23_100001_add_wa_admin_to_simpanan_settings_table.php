<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('simpanan_settings', function (Blueprint $table) {
            $table->string('wa_admin', 30)->nullable()->after('berlaku_mulai');
            $table->string('nama_verifikator_finance', 120)->nullable()->after('wa_admin');
        });
    }

    public function down(): void
    {
        Schema::table('simpanan_settings', function (Blueprint $table) {
            $table->dropColumn(['wa_admin', 'nama_verifikator_finance']);
        });
    }
};
