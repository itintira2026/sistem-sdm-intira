<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('simpanan_withdrawals', function (Blueprint $table) {
            $table->string('dokumen_instruksi')->nullable()->after('bukti_transfer');
            $table->string('dokumen_ttd')->nullable()->after('dokumen_instruksi');
        });
    }

    public function down(): void
    {
        Schema::table('simpanan_withdrawals', function (Blueprint $table) {
            $table->dropColumn(['dokumen_instruksi', 'dokumen_ttd']);
        });
    }
};
