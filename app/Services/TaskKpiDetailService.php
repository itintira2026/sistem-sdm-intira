<?php

namespace App\Services;

use Illuminate\Support\Collection;

/** Read-only, serializable explanation of the exact task basket used by composition. */
class TaskKpiDetailService
{
    public function division(string $key, Collection $tasks, array $percentages, ?float $expected, ?float $score): array
    {
        $weight = (float) $tasks->sum('weight_percent');
        $issues = [];
        if ($expected === null) $issues[] = 'Komposisi divisi belum diatur.';
        if ($tasks->isEmpty()) $issues[] = 'Tidak ada tugas aktif yang dihitung pada bulan ini.';
        if ($tasks->contains(fn ($a) => $a->weight_percent === null)) $issues[] = 'Ada tugas yang belum diberi bobot.';
        if ($expected !== null && abs($weight - $expected) > 0.000001) {
            $issues[] = $weight > $expected ? 'Total bobot melebihi porsi Tugas divisi.' : 'Total bobot kurang dari porsi Tugas divisi.';
        }
        if ($expected === 0.0) $issues[] = 'Porsi Tugas 0%; komponen ini tidak berkontribusi pada KPI divisi.';

        $rows = $tasks->map(function ($a) use ($percentages) {
            $task = $a->task;
            $pending = $a->entries->contains(fn ($e) => $e->hasSubmittedValue() && in_array($e->validation_status, ['pending', 'checked'], true));
            $submitted = $a->entries->contains(fn ($e) => $e->hasSubmittedValue() || $e->submitted_at !== null);
            $decided = $a->entries->contains(fn ($e) => in_array($e->validation_status, ['approved', 'rejected'], true));
            $approvedCount = $a->entries->where('validation_status', 'approved')->count();
            $rejectedCount = $a->entries->where('validation_status', 'rejected')->count();
            $current = $percentages[$a->id];
            $progress = $pending || (! $submitted && ! $decided) ? null : $current;
            $status = $pending ? 'Menunggu penilaian' : ($progress === null ? 'Belum diisi / belum dinilai' : ($current >= 100 ? 'Tercapai' : ($current > 0 ? 'Tercapai sebagian' : 'Tidak tercapai')));
            $note = null;
            if ($progress === null && ! $pending) $note = 'Pada progres berjalan, hari kerja tanpa isian tetap dihitung belum tercapai.';
            if ($task->repeat_mode === 'cumulative' && (float) $a->individual_target <= 0) $note = 'Mode kumulatif memerlukan target positif; progres menurut aturan sistem saat ini adalah 0%.';

            return [
                'title' => $task->title,
                'period_start' => $task->period_start?->format('d/m/Y'),
                'period_end' => $task->period_end?->format('d/m/Y'),
                'tracking' => match ($task->tracking_mode) {
                    'checklist' => 'Checklist',
                    'text' => 'Teks',
                    default => 'Numerik',
                },
                'mode' => ['daily_split' => 'Harian', 'once' => 'Sekali selesai', 'cumulative' => 'Kumulatif'][$task->repeat_mode] ?? $task->repeat_mode,
                'target' => in_array($task->tracking_mode, ['checklist', 'text'], true) ? 'Tidak menggunakan target angka' : $task->formatValue($a->individual_target),
                'weight' => $a->weight_percent === null ? null : (float) $a->weight_percent,
                'progress' => $progress,
                'points' => $progress === null || $a->weight_percent === null ? null : $progress / 100 * (float) $a->weight_percent,
                'status' => $status,
                'approved_count' => $approvedCount,
                'rejected_count' => $rejectedCount,
                'impact_note' => $pending
                    ? 'Isian yang menunggu belum masuk progres. Isian yang sudah diterima tetap dihitung sesuai aturan tugas.'
                    : ($approvedCount > 0 && $rejectedCount > 0
                        ? 'Isian yang diterima masuk progres; isian yang ditolak tidak menambah progres.'
                        : ($approvedCount > 0
                            ? 'Laporan diterima dan masuk ke progres tugas. Dampak KPI akhir mengikuti kelengkapan dan finalisasi periode.'
                            : ($rejectedCount > 0 ? 'Laporan tidak diterima dan tidak menambah progres tugas.' : null))),
                'note' => $note,
                'pending' => $pending,
            ];
        })->values()->all();
        if (collect($rows)->contains('pending', true)) $issues[] = 'Laporan yang sudah diisi masih menunggu keputusan penilai.';
        if (collect($rows)->contains(fn ($row) => $row['progress'] === null && ! $row['pending'])) $issues[] = 'Ada tugas belum diisi/dinilai; skor berjalan tetap mengikuti aturan hari belum tercapai.';

        return [
            'key' => $key,
            'label' => $tasks->first()?->task->division?->name ?? config('daily_report_fo.score_divisions.'.$key, $key),
            'expected_weight' => $expected, 'actual_weight' => $weight,
            'score' => $score === null ? null : $score * 100,
            'issues' => $issues, 'tasks' => $rows,
        ];
    }
}
