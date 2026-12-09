<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE e_learning_attempts MODIFY status ENUM('in_progress','waiting_review','completed','passed','remedial','failed') NOT NULL DEFAULT 'in_progress'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE e_learning_attempts MODIFY status ENUM('in_progress','waiting_review','completed','passed','failed') NOT NULL DEFAULT 'in_progress'");
        }
    }
};
