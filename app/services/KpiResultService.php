<?php

namespace App\Services;

use App\Models\ReportTemplateItem;
use App\Models\User;
use App\Services\Scoring\KpiAggregator;
use App\Services\Scoring\KpiCalculator;
use Carbon\Carbon;

class KpiResultService
{
    public function __construct(
        private ReportTemplateService $templates,
        private KpiDataLoader $loader,
        private KpiCalculator $calculator,
        private KpiAggregator $aggregator,
        private KpiOrgService $org,
        private KpiAttendanceLoader $attendanceLoader,
    ) {}

    public function divisionWeights(string $role): array
    {
        return config("daily_report_fo.division_weights.roles.{$role}")
            ?? config('daily_report_fo.division_weights.default', []);
    }

    /** Item template yang sudah AKTIF (draf tidak dihitung). */
    private function activeItems(string $role, Carbon $month)
    {
        return ReportTemplateItem::forSubject("role:{$role}")->forMonth($month)
            ->whereNotNull('activated_at')
            ->with('field.category')
            ->get()
            ->filter(fn($i) => $i->field && $i->field->is_active);
    }

    /** Spesifikasi item KPI aktif. */
    public function specs(string $role, Carbon $month): array
    {
        return $this->activeItems($role, $month)
            ->filter(fn($i) => $i->is_kpi)
            ->map(fn($i) => [
                'field_id'            => $i->field_id,
                'name'                => $i->field->name,
                'division'            => $this->templates->itemDivision($i),
                'weight'              => $i->weight,
                'formula'             => $i->effective('formula'),
                'direction'           => $i->effective('direction') ?? 'higher_better',
                'collect_mode'        => $i->effective('collect_mode') ?? 'sum',
                'input_source'        => $i->field->input_source,
                'limit_value'         => $i->limit_value,
                'limit_mode'          => $i->limit_mode,
                'limit_base_field_id' => $i->limit_base_field_id,
                'rollup'              => $i->rollup ?? 'self',
                'auto_source'         => $i->auto_source,
                'level'               => $i->effective('level') ?? 'user',
            ])
            ->values()
            ->all();
    }

    /** [field_id => rollup] untuk semua item aktif, termasuk yang bukan KPI (pembanding). */
    public function rollups(string $role, Carbon $month): array
    {
        return $this->activeItems($role, $month)
            ->mapWithKeys(fn($i) => [$i->field_id => $i->rollup ?? 'self'])
            ->all();
    }

    /**
     * Hasil semua user pada satu role di satu bulan. Belum disimpan ke mana pun.
     *
     * @return array{specs:array,users:\Illuminate\Support\Collection,rows:array,meta:array}
     */
    public function forRole(string $role, Carbon $month, ?array $userIds = null): array
    {
        if (in_array($role, ['staff', 'kadiv'], true)) {
            return $this->forPersons($role, $month, $userIds);
        }

        $specs = $this->specs($role, $month);

        $rollups = $this->rollups($role, $month);

        $users = User::role($role)->where('is_active', true)
            // Korwil juga punya role manager, tapi memakai template Korwil, bukan template AM
            ->when($role === 'manager', fn($q) => $q->whereDoesntHave(
                'roles',
                fn($r) => $r->where('name', 'korwil')
            ))
            ->when($userIds !== null, fn($q) => $q->whereIn('users.id', $userIds))
            ->orderBy('name')
            ->get();

        $fieldIds = collect($specs)->pluck('field_id')
            ->merge(collect($specs)->pluck('limit_base_field_id')->filter())
            ->unique()->values()->all();

        $managedFieldIds = array_values(array_filter(
            $fieldIds,
            fn($id) => ($rollups[$id] ?? 'self') === 'managed'
        ));

        $branchFieldIds = collect($specs)
            ->filter(fn ($s) => ($s['level'] ?? 'user') === 'branch')
            ->pluck('field_id')
            ->merge(
                $this->activeItems($role, $month)
                    ->filter(fn ($i) => ($i->effective('level') ?? 'user') === 'branch')
                    ->pluck('field_id')
            )
            ->unique()
            ->values()
            ->all();

        $allFieldIds = array_values(array_filter(
            $fieldIds,
            fn($id) => ($rollups[$id] ?? 'self') === 'all'
        ));
        $foBranchMap = ($role === 'fo' || $managedFieldIds || ($allFieldIds && $branchFieldIds))
            ? $this->org->foBranchMap()
            : [];

        [$allSummed] = $this->sumAllFo($allFieldIds, $month, $branchFieldIds, $foBranchMap);

        $branchesByUser = [];
        $userBranchMap = [];
        if ($role === 'fo') {
            $userBranchMap = $foBranchMap;
        } elseif (in_array($role, ['manager', 'korwil'], true)) {
            foreach ($users as $user) {
                $managedIds = $this->org->managedBranchIds($user);
                $branchesByUser[$user->id] = $managedIds;
                $userBranchMap[$user->id] = $managedIds;
            }
        }

        $modes = collect($specs)->pluck('collect_mode', 'field_id')->all();
        $selfData = $this->loader->forUsers(
            $users->pluck('id')->all(),
            $month,
            $fieldIds,
            $modes,
            $branchFieldIds,
            $userBranchMap
        );

        // Item kepatuhan otomatis: nilai dari laporan harian, bukan dari upload
        $attendanceFieldIds = collect($specs)
            ->filter(fn($s) => ($s['auto_source'] ?? null) === 'attendance')
            ->pluck('field_id')->all();

        if ($attendanceFieldIds) {
            $attendance = $this->attendanceLoader->forUsers($users->pluck('id')->all(), $month);

            foreach ($users as $user) {
                foreach ($attendanceFieldIds as $fieldId) {
                    $selfData[$user->id][$fieldId] = $attendance[$user->id];
                }
            }
        }

        // Rantai: user -> cabang yang dipegang -> FO di cabang itu
        $foByUser = [];

        if ($managedFieldIds) {
            foreach ($users as $user) {
                if (! isset($branchesByUser[$user->id])) {
                    $branchesByUser[$user->id] = $this->org->managedBranchIds($user);
                }
                $foByUser[$user->id] = $this->org->foIdsInBranches($foBranchMap, $branchesByUser[$user->id]);
            }
        }

        $allFoIds = array_values(array_unique(array_merge(...array_values($foByUser))));

        $foData = ($managedFieldIds && $allFoIds)
            ? $this->loader->forUsers($allFoIds, $month, $managedFieldIds, $modes, $branchFieldIds, $foBranchMap)
            : [];

        $weights = $this->divisionWeights($role);
        $rows = [];
        $meta = [];

        foreach ($users as $user) {
            $data = $selfData[$user->id] ?? [];
            $coverage = [];

            if ($managedFieldIds) {
                $branchManagedIds = array_values(array_intersect($managedFieldIds, $branchFieldIds));
                $userManagedIds = array_values(array_diff($managedFieldIds, $branchFieldIds));

                $summed = $userManagedIds
                    ? $this->aggregator->sum($foByUser[$user->id] ?? [], $foData, $userManagedIds)
                    : [];

                if ($branchManagedIds) {
                    $dedupedFoIds = $this->uniqueBranchFoIds($foByUser[$user->id] ?? [], $foBranchMap);
                    $summed += $this->aggregator->sum($dedupedFoIds, $foData, $branchManagedIds);
                }

                foreach ($allSummed as $fieldId => $entry) {
                    $data[$fieldId] = $entry;
                    $coverage[$fieldId] = $entry['covered'] . '/' . $entry['total'];
                }

                foreach ($summed as $fieldId => $entry) {
                    $data[$fieldId] = $entry;
                    $coverage[$fieldId] = $entry['covered'] . '/' . $entry['total'];
                }
            }

            $rows[$user->id] = $this->calculator->scoreUser($specs, $data, $weights);
            $rows[$user->id]['composition'] = app(KpiCompositionService::class)->forUser($user, $role, $month, $rows[$user->id]);
            $meta[$user->id] = [
                'branches' => $branchesByUser[$user->id] ?? [],
                'fo_count' => count($foByUser[$user->id] ?? []),
                'coverage' => $coverage,
            ];
        }

        return ['specs' => $specs, 'users' => $users, 'rows' => $rows, 'meta' => $meta];
    }

    /** Hasil Staff atau Kadiv: tiap orang dinilai dengan template per orangnya. Belum disimpan ke mana pun. */
    /** Hasil Staff atau Kadiv: tiap orang dinilai dengan template per orangnya. Belum disimpan ke mana pun. */
    public function forPersons(string $kind, Carbon $month, ?array $userIds = null): array
    {
        $exclude = $kind === 'staff' ? ['korwil', 'manager', 'kadiv'] : ['korwil', 'manager'];

        $users = User::role($kind)->where('is_active', true)->with('division')
            ->whereDoesntHave('roles', fn($q) => $q->whereIn('name', $exclude))
            ->when($userIds !== null, fn($q) => $q->whereIn('users.id', $userIds))
            ->orderBy('name')
            ->get();

        $itemsBySubject = ReportTemplateItem::whereIn('subject_key', $users->map(fn($u) => "user:{$u->id}")->all())
            ->forMonth($month)
            ->whereNotNull('activated_at')
            ->with('field.category')
            ->get()
            ->filter(fn($i) => $i->field && $i->field->is_active)
            ->groupBy('subject_key');

        $specsByUser = [];
        $rollupsByUser = [];

        foreach ($users as $user) {
            $items = $itemsBySubject->get("user:{$user->id}");
            $kpiItems = $items ? $items->filter(fn($i) => $i->is_kpi) : collect();

            if ($kpiItems->isEmpty() && app(KpiCompositionService::class)->settings("user:{$user->id}", $month)->isEmpty()) {
                continue;
            }

            $specsByUser[$user->id] = $kpiItems->map(fn($i) => $this->itemSpec($i))->values()->all();
            $rollupsByUser[$user->id] = ($items ?? collect())->mapWithKeys(fn($i) => [$i->field_id => $i->rollup ?? 'self'])->all();
        }

        $users = $users->filter(fn($u) => isset($specsByUser[$u->id]))->values();

        if ($users->isEmpty()) {
            return ['specs' => [], 'users' => collect(), 'rows' => [], 'meta' => []];
        }

        $allSpecs = collect(array_merge(...array_values($specsByUser)))->unique('field_id')->values()->all();
        $fieldIds = collect($allSpecs)->pluck('field_id')
            ->merge(collect($allSpecs)->pluck('limit_base_field_id')->filter())
            ->unique()->values()->all();
        $modes = collect($allSpecs)->pluck('collect_mode', 'field_id')->all();
        $userIdList = $users->pluck('id')->all();

        $data = $this->loader->forUsers($userIdList, $month, $fieldIds, $modes);

        $hasAttendance = collect($allSpecs)->contains(fn($s) => ($s['auto_source'] ?? null) === 'attendance');
        $attendance = $hasAttendance ? $this->attendanceLoader->forUsers($userIdList, $month) : [];

        $allFieldIds = collect($rollupsByUser)
            ->flatMap(fn($map) => array_keys(array_filter($map, fn($r) => $r === 'all')))
            ->unique()->values()->all();
        [$allSummed] = $this->sumAllFo($allFieldIds, $month);

        $weights = $this->divisionWeights($kind);
        $rows = [];
        $meta = [];

        foreach ($users as $user) {
            $userSpecs = $specsByUser[$user->id];
            $userData = $data[$user->id] ?? [];
            $coverage = [];

            foreach ($userSpecs as $spec) {
                if (($spec['auto_source'] ?? null) === 'attendance' && isset($attendance[$user->id])) {
                    $userData[$spec['field_id']] = $attendance[$user->id];
                }
            }

            foreach ($rollupsByUser[$user->id] as $fieldId => $rollup) {
                if ($rollup === 'all' && isset($allSummed[$fieldId])) {
                    $userData[$fieldId] = $allSummed[$fieldId];
                    $coverage[$fieldId] = $allSummed[$fieldId]['covered'] . '/' . $allSummed[$fieldId]['total'];
                }
            }

            $rows[$user->id] = $this->calculator->scoreUser($userSpecs, $userData, $weights);
            $rows[$user->id]['composition'] = app(KpiCompositionService::class)->forUser($user, $kind, $month, $rows[$user->id]);
            $meta[$user->id] = ['branches' => [], 'fo_count' => 0, 'coverage' => $coverage];
        }

        return ['specs' => $allSpecs, 'users' => $users, 'rows' => $rows, 'meta' => $meta];
    }

    private function itemSpec(ReportTemplateItem $i): array
    {
        return [
            'field_id'            => $i->field_id,
            'name'                => $i->field->name,
            'division'            => $this->templates->itemDivision($i),
            'weight'              => $i->weight,
            'formula'             => $i->effective('formula'),
            'direction'           => $i->effective('direction') ?? 'higher_better',
            'collect_mode'        => $i->effective('collect_mode') ?? 'sum',
            'input_source'        => $i->field->input_source,
            'limit_value'         => $i->limit_value,
            'limit_mode'          => $i->limit_mode,
            'limit_base_field_id' => $i->limit_base_field_id,
            'rollup'              => $i->rollup ?? 'self',
            'auto_source'         => $i->auto_source,
            'level'               => $i->effective('level') ?? 'user',
        ];
    }

    /** Jumlah data seluruh FO aktif per field. @return array{0:array,1:int} [data per field, jumlah FO] */
    private function sumAllFo(array $fieldIds, Carbon $month, array $branchFieldIds = [], array $foBranchMap = []): array
    {
        if (empty($fieldIds)) {
            return [[], 0];
        }

        $foIds = $this->org->activeFoIds();
        $data = $this->loader->forUsers($foIds, $month, $fieldIds, [], $branchFieldIds, $foBranchMap);

        $branchIds = array_values(array_intersect($fieldIds, $branchFieldIds));
        $userIds = array_values(array_diff($fieldIds, $branchFieldIds));

        $summed = $userIds ? $this->aggregator->sum($foIds, $data, $userIds) : [];
        if ($branchIds) {
            $dedupedFoIds = $this->uniqueBranchFoIds($foIds, $foBranchMap);
            $summed += $this->aggregator->sum($dedupedFoIds, $data, $branchIds);
        }

        return [$summed, count($foIds)];
    }

    /**
     * Ambil maksimal 1 FO perwakilan per cabang agar field bertipe level='branch'
     * tidak terhitung ganda saat diagregasi oleh AM/Korwil.
     *
     * @param array<int,int> $foIds
     * @param array<int,int> $foBranchMap
     * @return array<int,int>
     */
    private function uniqueBranchFoIds(array $foIds, array $foBranchMap): array
    {
        $seenBranches = [];
        $uniqueFoIds = [];

        foreach ($foIds as $foId) {
            $bid = $foBranchMap[$foId] ?? null;
            if (! $bid || isset($seenBranches[$bid])) {
                continue;
            }
            $seenBranches[$bid] = true;
            $uniqueFoIds[] = $foId;
        }

        return $uniqueFoIds;
    }
}
