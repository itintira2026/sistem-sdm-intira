<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tasks MODIFY tracking_mode ENUM('numeric','checklist','text') NOT NULL");
        } else {
            Schema::table('tasks', function (Blueprint $table): void {
                $table->enum('tracking_mode', ['numeric', 'checklist', 'text'])->change();
            });
        }

        Schema::table('task_entries', function (Blueprint $table): void {
            if (! Schema::hasColumn('task_entries', 'value_text')) {
                $table->text('value_text')->nullable()->after('value_checklist');
            }
        });
    }

    public function down(): void
    {
        DB::table('tasks')->where('tracking_mode', 'text')->update(['tracking_mode' => 'checklist']);

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tasks MODIFY tracking_mode ENUM('numeric','checklist') NOT NULL");
        } else {
            Schema::table('tasks', function (Blueprint $table): void {
                $table->enum('tracking_mode', ['numeric', 'checklist'])->change();
            });
        }

        Schema::table('task_entries', function (Blueprint $table): void {
            if (Schema::hasColumn('task_entries', 'value_text')) {
                $table->dropColumn('value_text');
            }
        });
    }
};
