<?php

namespace App\Services\Scoring;

use Carbon\Carbon;

/** Mengubah baris rekonsiliasi jadi catatan simpanan dan sebaliknya. Tanpa database. */
final class KpiSnapshotMapper
{
    /** @param array $row satu baris dari KpiReportPresenter::build()['rows'] */
    public function toRecord(array $row): array
    {
        $user = $row['user'];

        return [
            'user_id'       => $user->id,
            'user_name'     => $user->name,
            'username'      => $user->username,
            'branch_id'     => $row['branch_id'] ?? null,
            'branch_label'  => $row['branch'],
            'am_label'      => $row['am'],
            'korwil_label'  => $row['korwil'],
            'fo_count'      => $row['fo_count'],
            'total_percent' => $row['total']['percent'],
            'payload'       => [
                'divisions' => $row['divisions'],
                'items'     => $row['items'],
                'total'     => $row['total'],
                'excluded'  => $row['excluded'],
                'coverage'  => $row['coverage'],
                'moves'     => $row['moves'] ?? [],
                'notes'     => $row['notes'] ?? [],
                'composition' => $row['composition'] ?? null,
                ... (array_key_exists('task_details', $row) ? ['task_details' => $row['task_details']] : []),
            ],
        ];
    }

    /** @param array $record bentuk array dari baris tabel snapshot */
    public function fromRecord(array $record): array
    {
        $payload = $record['payload'];

        return [
            'user'      => (object) [
                'id'       => $record['user_id'],
                'name'     => $record['user_name'],
                'username' => $record['username'],
            ],
            'branch'    => $record['branch_label'] ?? '-',
            'branch_id' => $record['branch_id'] ?? null,
            'am'        => $record['am_label'] ?? '-',
            'korwil'    => $record['korwil_label'] ?? '-',
            'fo_count'  => $record['fo_count'],
            'divisions' => $payload['divisions'],
            'items'     => $payload['items'],
            'total'     => $payload['total'],
            'excluded'  => $payload['excluded'],
            'coverage'  => $payload['coverage'],
            'moves'     => $payload['moves'] ?? [],
            'notes'     => $payload['notes'] ?? [],
        ] + (array_key_exists('task_details', $payload) ? ['task_details' => $payload['task_details']] : [])
            + (isset($payload['composition']) ? ['composition' => $payload['composition']] : []);
    }

    /** Menyusun laporan lengkap (bentuknya sama dengan KpiReportPresenter::build). */
    public function buildReport(string $role, Carbon $month, array $rows): array
    {
        $divisionKeys = [];
        $specs = [];

        foreach ($rows as $row) {
            foreach (array_keys($row['divisions']) as $key) $divisionKeys[$key] = true;
            foreach ($row['items'] as $item) {
                $divisionKeys[$item['division']] = true;
                $specs[$item['field_id']] ??= ['field_id' => $item['field_id'], 'name' => $item['name']];
            }
        }

        $totals = array_values(array_filter(
            array_map(fn($r) => $r['total']['percent'], $rows),
            fn($p) => $p !== null
        ));

        return [
            'role'         => $role,
            'month'        => $month,
            'specs'        => array_values($specs),
            'divisionKeys' => array_keys($divisionKeys),
            'rows'         => array_values($rows),
            'stats'        => [
                'users'     => count($rows),
                'scored'    => count($totals),
                'average'   => $totals ? round(array_sum($totals) / count($totals), 1) : null,
                'attention' => count(array_filter($rows, fn($r) => $r['excluded'] > 0 || $r['coverage'] || !empty($r['composition']['issue']))),
            ],
        ];
    }
}
