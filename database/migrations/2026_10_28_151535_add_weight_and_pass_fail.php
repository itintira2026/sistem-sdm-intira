<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_template_items', function (Blueprint $table) {
            $table->decimal('weight', 5, 2)->nullable()->after('is_kpi');
        });

        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('report_fields', fn (Blueprint $table) => $table->enum('formula', ['ratio', 'cap_actual', 'threshold', 'green_count', 'pass_fail'])->nullable()->change());
            Schema::table('report_template_items', fn (Blueprint $table) => $table->enum('formula', ['ratio', 'cap_actual', 'threshold', 'green_count', 'pass_fail'])->nullable()->change());
        } else {
            $enum = "ENUM('ratio','cap_actual','threshold','green_count','pass_fail') NULL";
            DB::statement("ALTER TABLE report_fields MODIFY formula {$enum}");
            DB::statement("ALTER TABLE report_template_items MODIFY formula {$enum}");
        }
    }

    public function down(): void
    {
        DB::table('report_fields')->where('formula', 'pass_fail')->update(['formula' => null]);
        DB::table('report_template_items')->where('formula', 'pass_fail')->update(['formula' => null]);

        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('report_fields', fn (Blueprint $table) => $table->enum('formula', ['ratio', 'cap_actual', 'threshold', 'green_count'])->nullable()->change());
            Schema::table('report_template_items', fn (Blueprint $table) => $table->enum('formula', ['ratio', 'cap_actual', 'threshold', 'green_count'])->nullable()->change());
        } else {
            $enum = "ENUM('ratio','cap_actual','threshold','green_count') NULL";
            DB::statement("ALTER TABLE report_fields MODIFY formula {$enum}");
            DB::statement("ALTER TABLE report_template_items MODIFY formula {$enum}");
        }

        Schema::table('report_template_items', function (Blueprint $table) {
            $table->dropColumn('weight');
        });
    }
};
