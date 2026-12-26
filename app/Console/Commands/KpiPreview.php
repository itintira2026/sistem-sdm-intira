<?php

namespace App\Console\Commands;

use App\Services\KpiResultService;
use App\Services\ReportTemplateService;
use App\Services\Scoring\FieldScore;
use Illuminate\Console\Command;

class KpiPreview extends Command
{
    protected $signature = 'kpi:preview {role=fo} {month?} {--user= : username untuk melihat rincian per item}';

    protected $description = 'Pratinjau hasil KPI dari template aktif (tidak menyimpan apa pun)';

    public function handle(KpiResultService $service, ReportTemplateService $templates): int
    {
        $role = $this->argument('role');
        $month = $templates->month($this->argument('month'));

        $result = $service->forRole($role, $month);

        if (empty($result['specs'])) {
            $this->warn("Tidak ada item KPI aktif di template {$role} bulan {$month->format('Y-m')}. Aktifkan template dulu.");

            return self::SUCCESS;
        }

        $fmt = fn(FieldScore $s) => $s->isScored() ? $s->percent(1) . '%' : $s->status;
        $divisionKeys = collect($result['specs'])->pluck('division')->unique()->values();
        $only = $this->option('user');

        $this->info("Role {$role} · {$month->format('Y-m')} · " . count($result['specs']) . ' item KPI aktif');

        $table = [];

        foreach ($result['users'] as $user) {
            if ($only && $user->username !== $only) {
                continue;
            }

            $r = $result['rows'][$user->id];
            $info = $result['meta'][$user->id] ?? null;
            $row = [$user->username, $user->name . ($info && $info['fo_count'] ? " ({$info['fo_count']} FO)" : '')];

            foreach ($divisionKeys as $key) {
                $row[] = isset($r['divisions'][$key]) ? $fmt($r['divisions'][$key]['score']) : '-';
            }

            $row[] = $fmt($r['total']);
            $table[] = $row;

            if ($only) {
                if ($info && $info['branches']) {
                    $this->line('Cabang dipegang (id): ' . implode(', ', $info['branches'])
                        . ' · FO: ' . $info['fo_count']
                        . ' · terisi per field: ' . json_encode($info['coverage']));
                }

                $detail = [];

                foreach ($r['divisions'] as $key => $div) {
                    foreach ($div['items'] as $item) {
                        $detail[] = [
                            $key,
                            $item['spec']['name'],
                            $item['spec']['weight'] ?? '-',
                            $item['value'] ?? '-',
                            $item['limit'] ?? '-',
                            $fmt($item['score']),
                        ];
                    }
                }

                $this->table(['Divisi', 'Item', 'Bobot', 'Nilai', 'Batas/Target', 'Skor'], $detail);
            }
        }

        $this->table(array_merge(['Username', 'Nama'], $divisionKeys->all(), ['TOTAL']), $table);

        return self::SUCCESS;
    }
}
