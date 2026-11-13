<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_fields', function (Blueprint $table) {
            $table->enum('input_source', ['form', 'upload'])->default('form')->after('input_type');
        });

        Schema::table('report_template_items', function (Blueprint $table) {
            $table->decimal('limit_value', 15, 4)->nullable()->after('weight');
            $table->enum('limit_mode', ['absolute', 'percent_of'])->default('absolute')->after('limit_value');
            $table->foreignId('limit_base_field_id')->nullable()->after('limit_mode')
                ->constrained('report_fields')->nullOnDelete();
            $table->enum('rollup', ['self', 'managed', 'all'])->default('self')->after('limit_base_field_id');
        });
    }

    public function down(): void
    {
        Schema::table('report_template_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('limit_base_field_id');
            $table->dropColumn(['limit_value', 'limit_mode', 'rollup']);
        });

        Schema::table('report_fields', function (Blueprint $table) {
            $table->dropColumn('input_source');
        });
    }
};
