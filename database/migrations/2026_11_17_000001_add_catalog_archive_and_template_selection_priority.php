<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_fields', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
        });
        Schema::table('report_template_items', function (Blueprint $table) {
            $table->unsignedBigInteger('selection_priority')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('report_template_items', fn (Blueprint $table) => $table->dropColumn('selection_priority'));
        Schema::table('report_fields', fn (Blueprint $table) => $table->dropColumn('archived_at'));
    }
};
