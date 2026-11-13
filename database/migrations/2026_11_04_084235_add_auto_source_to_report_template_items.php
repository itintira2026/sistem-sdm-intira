<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_template_items', function (Blueprint $table) {
            // null = ikut master. 'attendance' = dihitung otomatis dari laporan harian.
            $table->string('auto_source', 30)->nullable()->after('rollup');
        });
    }

    public function down(): void
    {
        Schema::table('report_template_items', function (Blueprint $table) {
            $table->dropColumn('auto_source');
        });
    }
};
