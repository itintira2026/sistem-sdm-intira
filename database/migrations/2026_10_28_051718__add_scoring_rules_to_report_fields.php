<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_fields', function (Blueprint $table) {
            $table->enum('level', ['user', 'branch'])->default('user')->after('input_type');
            $table->enum('collect_mode', ['sum', 'latest'])->default('sum')->after('level');
            $table->enum('formula', ['ratio', 'cap_actual', 'threshold', 'green_count'])
                ->nullable()->after('collect_mode');
            $table->enum('direction', ['higher_better', 'lower_better'])
                ->default('higher_better')->after('formula');
            $table->string('score_division', 30)->nullable()->after('direction');
        });
    }

    public function down(): void
    {
        Schema::table('report_fields', function (Blueprint $table) {
            $table->dropColumn(['level', 'collect_mode', 'formula', 'direction', 'score_division']);
        });
    }
};
