<?php

namespace App\Services\Daily;

/** Kepatuhan: hari ada laporan dibagi hari kerja yang sudah lewat. */
final class AttendanceCalculator
{
    /**
     * @param array<int,string> $workdays    tanggal hari kerja (Y-m-d)
     * @param array<int,string> $reportDates tanggal yang punya laporan (Y-m-d)
     * @return array{done:int,total:int,ratio:?float}
     */
    public function compute(array $workdays, array $reportDates, string $today): array
    {
        $elapsed = array_values(array_unique(array_filter($workdays, fn($d) => $d <= $today)));
        $reported = array_flip($reportDates);

        $done = count(array_filter($elapsed, fn($d) => isset($reported[$d])));
        $total = count($elapsed);

        return ['done' => $done, 'total' => $total, 'ratio' => $total > 0 ? (float) ($done / $total) : null];
    }
    /** Bentuk yang dibaca mesin skor: nilai = hari terisi, target = hari kerja yang sudah lewat. */
    public function toEntry(array $result): array
    {
        return [
            'value'  => (float) $result['done'],
            'target' => $result['total'] > 0 ? (float) $result['total'] : null,
            'actual' => null,
        ];
    }
}
