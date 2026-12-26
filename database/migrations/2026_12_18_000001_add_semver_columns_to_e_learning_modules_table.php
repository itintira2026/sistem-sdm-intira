<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('e_learning_modules', function (Blueprint $table): void {
            if (! Schema::hasColumn('e_learning_modules', 'version_label')) {
                $table->string('version_label', 20)->default('1.0.0')->after('version');
            }
            if (! Schema::hasColumn('e_learning_modules', 'version_note')) {
                $table->string('version_note', 255)->nullable()->after('version_label');
            }
        });

        DB::table('e_learning_modules')
            ->select(['id', 'version'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $major = max(1, (int) ($row->version ?? 1));
                    DB::table('e_learning_modules')
                        ->where('id', $row->id)
                        ->update(['version_label' => "{$major}.0.0"]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('e_learning_modules', function (Blueprint $table): void {
            if (Schema::hasColumn('e_learning_modules', 'version_note')) {
                $table->dropColumn('version_note');
            }
            if (Schema::hasColumn('e_learning_modules', 'version_label')) {
                $table->dropColumn('version_label');
            }
        });
    }
};
