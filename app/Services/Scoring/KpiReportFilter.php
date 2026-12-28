<?php

namespace App\Services\Scoring;

/** Menyaring laporan KPI ke user tertentu dan menghitung ulang ringkasannya. Tanpa database. */
final class KpiReportFilter
{
    public function search(array $report, string $search): array
    {
        $search = trim($search);
        if ($search === '') {
            return $report;
        }
        $ids = array_map(fn ($row) => (int) $row['user']->id, array_filter($report['rows'], fn ($row) => mb_stripos($row['user']->name ?? '', $search) !== false || mb_stripos($row['user']->username ?? '', $search) !== false));

        return $this->onlyUsers($report, $ids);
    }

    /** @param array<int,int>|null $userIds null = tanpa batas */
    public function onlyUsers(array $report, ?array $userIds): array
    {
        if ($userIds === null) {
            return $report;
        }

        $allowed = array_flip(array_map('intval', $userIds));

        $rows = array_values(array_filter(
            $report['rows'],
            fn ($r) => isset($allowed[(int) $r['user']->id])
        ));

        $totals = array_values(array_filter(
            array_map(fn ($r) => $r['total']['percent'] ?? null, $rows),
            fn ($p) => $p !== null
        ));

        $report['rows'] = $rows;
        $report['stats'] = [
            'users' => count($rows),
            'scored' => count($totals),
            'average' => $totals ? round(array_sum($totals) / count($totals), 1) : null,
            'attention' => count(array_filter($rows, fn ($r) => $r['excluded'] > 0 || $r['coverage'] || ! empty($r['composition']['issue']))),
        ];

        return $report;
    }
}
