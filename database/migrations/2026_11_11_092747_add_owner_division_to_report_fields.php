<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_fields', function (Blueprint $table) {
            $table->foreignId('owner_division_id')->nullable()->after('category_id')
                ->constrained('divisions')->nullOnDelete();
        });

        // Isi awal dari divisi penilaian atau kategori. Yang tidak terpetakan tetap Umum.
        $divisionIds = DB::table('divisions')->pluck('id', 'code');
        $categories = DB::table('report_categories')->pluck('code', 'id');
        $categoryMap = [
            'metrik_bisnis' => 'bisnis',
            'marketing' => 'bisnis',
            'sdm' => 'hr',
            'keuangan' => 'finance',
            'operasional' => 'operasional',
        ];

        foreach (DB::table('report_fields')->orderBy('id')->get(['id', 'category_id', 'score_division']) as $f) {
            $key = $f->score_division ?: ($categoryMap[$categories[$f->category_id] ?? ''] ?? null);
            $id = $key ? ($divisionIds[$key] ?? null) : null;

            if ($id) {
                DB::table('report_fields')->where('id', $f->id)->update(['owner_division_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('report_fields', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_division_id');
        });
    }
};
