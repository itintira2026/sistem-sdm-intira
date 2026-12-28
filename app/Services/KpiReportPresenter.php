<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchUser;
use App\Models\ReportField;
use App\Services\Scoring\KpiItemFormatter;
use Carbon\Carbon;

/** Menyusun hasil KPI jadi baris siap tampil dan siap export. */
class KpiReportPresenter
{
    public function __construct(
        private KpiResultService $results,
        private KpiOrgService $org,
        private KpiItemFormatter $fmt,
        private KpiContextService $context,
    ) {}

    public function build(string $role, Carbon $month, ?int $branchId = null, ?array $userIds = null): array
    {
        $foBranchMap = $role === 'fo' ? $this->org->foBranchMap() : [];
        if ($role === 'fo' && $branchId) {
            $branchUsers = array_keys(array_filter($foBranchMap, fn ($branch) => $branch === $branchId));
            $userIds = $userIds === null ? $branchUsers : array_values(array_intersect($userIds, $branchUsers));
        }

        $result = $this->results->forRole($role, $month, $userIds);

        $report = [
            'role'         => $role,
            'month'        => $month,
            'specs'        => $result['specs'],
            'divisionKeys' => [],
            'rows'         => [],
            'stats'        => ['users' => 0, 'scored' => 0, 'average' => null, 'attention' => 0],
        ];


        $branchNames = Branch::pluck('name', 'id');
        $report['divisionKeys'] = collect($result['specs'])->pluck('division')->unique()->values()->all();
        $managers = $role === 'fo' ? $this->managersByBranch(array_values(array_unique($foBranchMap))) : [];
        $context = $this->context->forUsers($role, $month, $result['users']);

        $totals = [];

        foreach ($result['users'] as $user) {
            $r = $result['rows'][$user->id];
            $meta = $result['meta'][$user->id] ?? ['coverage' => [], 'fo_count' => 0];

            $am = '-';
            $korwil = '-';
            $rowBranchId = null;

            if ($role === 'fo') {
                $bid = $foBranchMap[$user->id] ?? null;
                $rowBranchId = $bid;
                $branchLabel = $bid ? ($branchNames[$bid] ?? '-') : '-';
                $am = $managers[$bid]['am'] ?? '-';
                $korwil = $managers[$bid]['korwil'] ?? '-';
            } elseif (in_array($role, ['staff', 'kadiv'], true)) {
                $branchLabel = $user->division?->name ?? '-';
            } else {
                $ids = $this->org->managedBranchIds($user);
                $branchLabel = collect($ids)->map(fn($id) => $branchNames[$id] ?? '-')->implode(', ') ?: '-';
            }

            $divisions = [];
            $items = [];

            foreach ($r['divisions'] as $key => $div) {
                $divisions[$key] = $this->fmt->total($div['score']);

                foreach ($div['items'] as $item) {
                    $items[] = [
                        'division' => $key,
                        'field_id' => $item['spec']['field_id'],
                        'name'     => $item['spec']['name'],
                        'weight'   => $item['spec']['weight'] ?? null,
                        'value'    => $item['value'],
                        'limit'    => $item['limit'],
                    ] + $this->fmt->item($item);
                }
            }

            $composition = $r['composition'] ?? null;
            if ($composition !== null) {
                $divisions = [];
                foreach ($composition['divisions'] as $key => $score) {
                    $divisions[$key] = $this->fmt->total($score === null ? \App\Services\Scoring\FieldScore::skipped('no_data') : new \App\Services\Scoring\FieldScore($score));
                }
            }
            $totalScore = $composition === null ? $r['total'] : ($composition['total'] === null ? \App\Services\Scoring\FieldScore::skipped('no_data') : new \App\Services\Scoring\FieldScore($composition['total']));
            $total = $this->fmt->total($totalScore);
            if ($composition !== null && !$totalScore->isScored()) $total['label'] = 'Belum lengkap';
            if ($composition !== null && $totalScore->isScored()) {
                $total['percent'] = $totalScore->percent(3);
                $total['label'] = $total['percent'] . '%';
            }
            $excluded = $this->fmt->excludedCount($r['divisions']);
            $coverage = $this->incompleteCoverage($meta['coverage'] ?? []);

            if ($role !== 'fo' && ($meta['fo_count'] ?? 0) === 0 && collect($result['specs'])->contains(fn($s) => ($s['rollup'] ?? 'self') === 'managed')) {
                $coverage = 'Tidak ada FO di cabang yang dipegang';
            }

            if ($total['scored']) {
                $totals[] = $total['percent'];
            }

            $report['rows'][] = [
                'user'      => $user,
                'branch'    => $branchLabel,
                'branch_id' => $rowBranchId,
                'am'        => $am,
                'korwil'    => $korwil,
                'fo_count'  => $meta['fo_count'] ?? 0,
                'divisions' => $divisions,
                'items'     => $items,
                'total'     => $total,
                'excluded'  => $excluded,
                'coverage'  => $coverage,
                'moves'     => $context[$user->id]['moves'] ?? [],
                'notes'     => array_merge($context[$user->id]['notes'] ?? [], !empty($composition['issue']) ? [$composition['issue']] : []),
                'composition' => $composition,
                'task_details' => $composition['task_details'] ?? ['mode' => 'legacy', 'divisions' => []],
            ];

            if ($excluded > 0 || $coverage || !empty($composition['issue'])) {
                $report['stats']['attention']++;
            }
        }

        $report['divisionKeys'] = array_values(array_unique(array_merge($report['divisionKeys'], ...array_map(fn($r) => array_keys($r['divisions']), $report['rows']))));
        $report['stats']['users'] = count($report['rows']);
        $report['stats']['scored'] = count($totals);
        $report['stats']['average'] = $totals ? round(array_sum($totals) / count($totals), 1) : null;

        return $report;
    }

    /** Teks cakupan terburuk, mis. "Selisih Kas: 0/3 FO punya data", atau null kalau lengkap. */
    private function incompleteCoverage(array $coverage): ?string
    {
        if (empty($coverage)) {
            return null;
        }

        $names = ReportField::whereIn('id', array_keys($coverage))->pluck('name', 'id');
        $worst = null;

        foreach ($coverage as $fieldId => $c) {
            [$covered, $total] = array_map('intval', explode('/', $c));

            if (
                $total > 0 && $covered < $total
                && ($worst === null || $covered / $total < $worst[0] / $worst[1])
            ) {
                $worst = [$covered, $total, $names[$fieldId] ?? "field #{$fieldId}"];
            }
        }

        return $worst ? "{$worst[2]}: {$worst[0]}/{$worst[1]} FO punya data" : null;
    }

    /** @return array<int,array{am:string,korwil:string}> */
    private function managersByBranch(array $branchIds): array
    {
        if (empty($branchIds)) {
            return [];
        }

        $bucket = [];

        $rows = BranchUser::where('is_active', true)
            ->where('is_manager', true)
            ->whereIn('branch_id', $branchIds)
            ->with('user.roles')
            ->get();

        foreach ($rows as $row) {
            $user = $row->user;

            if (! $user || ! $user->is_active) {
                continue;
            }

            $roles = $user->roles->pluck('name');

            if ($roles->contains('korwil')) {
                $bucket[$row->branch_id]['korwil'][] = $user->name;
            } elseif ($roles->contains('manager')) {
                $bucket[$row->branch_id]['am'][] = $user->name;
            }
        }

        $out = [];

        foreach ($bucket as $bid => $groups) {
            $out[$bid] = [
                'am'     => implode(', ', $groups['am'] ?? []) ?: '-',
                'korwil' => implode(', ', $groups['korwil'] ?? []) ?: '-',
            ];
        }

        return $out;
    }
}
