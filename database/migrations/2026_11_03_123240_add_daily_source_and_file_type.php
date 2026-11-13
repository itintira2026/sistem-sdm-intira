<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE report_fields MODIFY input_type ENUM('checkbox','number','text','photo','photo_number','time','file') NOT NULL");
        DB::statement("ALTER TABLE report_fields MODIFY input_source ENUM('form','upload','daily') NOT NULL DEFAULT 'form'");
    }

    public function down(): void
    {
        DB::table('report_fields')->where('input_source', 'daily')->update(['input_source' => 'upload']);
        DB::table('report_fields')->where('input_type', 'file')->update(['input_type' => 'text']);

        DB::statement("ALTER TABLE report_fields MODIFY input_type ENUM('checkbox','number','text','photo','photo_number','time') NOT NULL");
        DB::statement("ALTER TABLE report_fields MODIFY input_source ENUM('form','upload') NOT NULL DEFAULT 'form'");
    }
};
