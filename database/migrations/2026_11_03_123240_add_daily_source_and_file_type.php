<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('report_fields', function (Blueprint $table) {
                $table->enum('input_type', ['checkbox', 'number', 'text', 'photo', 'photo_number', 'time', 'file'])->change();
                $table->enum('input_source', ['form', 'upload', 'daily'])->default('form')->change();
            });
        } else {
            DB::statement("ALTER TABLE report_fields MODIFY input_type ENUM('checkbox','number','text','photo','photo_number','time','file') NOT NULL");
            DB::statement("ALTER TABLE report_fields MODIFY input_source ENUM('form','upload','daily') NOT NULL DEFAULT 'form'");
        }
    }

    public function down(): void
    {
        DB::table('report_fields')->where('input_source', 'daily')->update(['input_source' => 'upload']);
        DB::table('report_fields')->where('input_type', 'file')->update(['input_type' => 'text']);

        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('report_fields', function (Blueprint $table) {
                $table->enum('input_type', ['checkbox', 'number', 'text', 'photo', 'photo_number', 'time'])->change();
                $table->enum('input_source', ['form', 'upload'])->default('form')->change();
            });
        } else {
            DB::statement("ALTER TABLE report_fields MODIFY input_type ENUM('checkbox','number','text','photo','photo_number','time') NOT NULL");
            DB::statement("ALTER TABLE report_fields MODIFY input_source ENUM('form','upload') NOT NULL DEFAULT 'form'");
        }
    }
};
