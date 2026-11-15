<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class KpiReportExport implements FromArray, WithHeadings, WithTitle
{
    public function __construct(private array $report) {}

    public function headings(): array
    {
        $isFo = $this->report['role'] === 'fo';
        $isPerson = in_array($this->report['role'], ['staff', 'kadiv'], true);
        $divisionLabels = \App\Models\Division::pluck('name', 'code')->all() + config('daily_report_fo.score_divisions', []);

        $headings = ['Username', 'Nama', 'Cabang'];
        $headings = array_merge($headings, $isFo ? ['AM', 'Korwil'] : ($isPerson ? [] : ['Jumlah FO']));

        foreach ($this->report['divisionKeys'] as $key) {
            $headings[] = 'Divisi ' . ($divisionLabels[$key] ?? $key) . ' (%)';
        }

        foreach ($this->report['specs'] as $spec) {
            $headings[] = "{$spec['name']} - nilai";
            $headings[] = "{$spec['name']} - batas/target";
            $headings[] = "{$spec['name']} - status";
            $headings[] = "{$spec['name']} - poin";
        }

        return array_merge($headings, ['KPI Tugas (%)', 'Bobot Tugas (%)', 'KPI Hasil (%)', 'Bobot Hasil (%)', 'TOTAL KPI (%)', 'Catatan']);
    }

    public function array(): array
    {
        $isFo = $this->report['role'] === 'fo';
        $isPerson = in_array($this->report['role'], ['staff', 'kadiv'], true);
        $rows = [];

        foreach ($this->report['rows'] as $row) {
            $line = [$row['user']->username, $row['user']->name, $row['branch']];
            $line = array_merge($line, $isFo ? [$row['am'], $row['korwil']] : ($isPerson ? [] : [$row['fo_count']]));

            foreach ($this->report['divisionKeys'] as $key) {
                $line[] = $row['divisions'][$key]['percent'] ?? ($row['divisions'][$key]['label'] ?? '-');
            }

            $byField = collect($row['items'])->keyBy('field_id');

            foreach ($this->report['specs'] as $spec) {
                $item = $byField->get($spec['field_id']);

                $line[] = $item['value'] ?? '';
                $line[] = $item['limit'] ?? '';
                $line[] = $item['label'] ?? '';
                $line[] = $item['points'] ?? '';
            }

            $notes = [];

            if ($row['excluded'] > 0) {
                $notes[] = "{$row['excluded']} item belum bisa dinilai";
            }

            if ($row['coverage']) {
                $notes[] = $row['coverage'];
            }

            $line[] = isset($row['composition']['task']) ? $row['composition']['task'] * 100 : '';
            $line[] = isset($row['composition']) ? $row['composition']['task_weight'] * 100 : '';
            $line[] = isset($row['composition']['result']) ? $row['composition']['result'] * 100 : '';
            $line[] = isset($row['composition']) ? $row['composition']['result_weight'] * 100 : '';
            $line[] = $row['total']['percent'] ?? $row['total']['label'];
            $line[] = implode('; ', $notes);

            $rows[] = $line;
        }

        return $rows;
    }

    public function title(): string
    {
        return 'Rekonsiliasi KPI';
    }
}
