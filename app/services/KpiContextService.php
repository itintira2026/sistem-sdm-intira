<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\ReportTarget;
use App\Models\User;
use App\Services\Scoring\BranchMovementAnalyzer;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class KpiContextService
{
    private const MAX_NOTES = 5;

    public function __construct(
        private KpiOrgService $org,
        private BranchMovementAnalyzer $analyzer,
    ) {}

    /**
     * Penanda perpindahan cabang dan catatan penyesuaian target per user.
     *
     * @return array<int,array{moves:array<int,string>,notes:array<int,string>}>
     */
    public function forUsers(string $role, Carbon $month, Collection $users): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        $managerial = in_array($role, ['manager', 'korwil'], true);
        $foBranchMap = ($managerial || $role === 'fo') ? $this->org->foBranchMap() : [];
        $foIdsByUser = [];
        $managedByUser = [];

        if ($managerial) {
            foreach ($users as $user) {
                $managedByUser[$user->id] = $this->org->managedBranchIds($user);
                $foIdsByUser[$user->id] = $this->org->foIdsInBranches($foBranchMap, $managedByUser[$user->id]);
            }
        }

        $reportsByFo = $this->reportsByFo($month);
        $branchNames = Branch::pluck('name', 'id')->all();

        $subjectIds = array_values(array_unique(array_merge(
            $users->pluck('id')->all(),
            ...array_values($foIdsByUser ?: [[]])
        )));

        $notes = $this->targetNotes($month, $subjectIds);
        $branchNotes = $this->branchTargetNotes($month, $role, $users, $foBranchMap, $managedByUser);
        $names = User::whereIn('id', $subjectIds)->pluck('name', 'id')->all();
        $out = [];

        foreach ($users as $user) {
            $moves = [];
            $own = array_values(array_unique(array_merge(
                $notes[$user->id] ?? [],
                $branchNotes[$user->id] ?? []
            )));

            if ($role === 'fo') {
                $branches = [];

                foreach ($reportsByFo[$user->id] ?? [] as $branchId => $info) {
                    $branches[] = ['branch_id' => $branchId, 'count' => $info['count'], 'first' => $info['first']];
                }

                $note = $this->analyzer->foNote($branches, $branchNames);
                $moves = $note ? [$note] : [];
            }

            if ($managerial) {
                $m = $this->analyzer->movement($managedByUser[$user->id], $foIdsByUser[$user->id], $reportsByFo);
                $moves = $this->analyzer->managerNotes($m['in'], $m['out']);

                foreach ($foIdsByUser[$user->id] as $foId) {
                    foreach ($notes[$foId] ?? [] as $text) {
                        $own[] = ($names[$foId] ?? "FO #{$foId}") . ': ' . $text;
                    }
                }
            }

            if (count($own) > self::MAX_NOTES) {
                $extra = count($own) - self::MAX_NOTES;
                $own = array_slice($own, 0, self::MAX_NOTES);
                $own[] = "dan {$extra} catatan lain";
            }

            $out[$user->id] = ['moves' => $moves, 'notes' => $own];
        }

        return $out;
    }

    /** @return array<int,array<int,array{count:int,first:string}>> [foId][branchId] */
    private function reportsByFo(Carbon $month): array
    {
        $rows = DB::table('daily_report_fo')
            ->whereBetween('tanggal', [
                $month->copy()->startOfMonth()->toDateString(),
                $month->copy()->endOfMonth()->toDateString(),
            ])
            ->selectRaw('user_id, branch_id, COUNT(*) as total, MIN(tanggal) as first_date')
            ->groupBy('user_id', 'branch_id')
            ->get();

        $out = [];

        foreach ($rows as $r) {
            $out[(int) $r->user_id][(int) $r->branch_id] = [
                'count' => (int) $r->total,
                'first' => substr((string) $r->first_date, 0, 10),
            ];
        }

        return $out;
    }

    /** @return array<int,array<int,string>> [userId] => catatan unik */
    private function targetNotes(Carbon $month, array $subjectIds): array
    {
        if (empty($subjectIds)) {
            return [];
        }

        return ReportTarget::where('period_month', $month->copy()->startOfMonth()->toDateString())
            ->where('subject_type', 'user')
            ->whereIn('subject_id', $subjectIds)
            ->whereNotNull('note')
            ->get(['subject_id', 'note'])
            ->groupBy('subject_id')
            ->map(fn($rows) => $rows->pluck('note')->map(fn($n) => trim($n))->filter()->unique()->values()->all())
            ->all();
    }

    /** @return array<int,array<int,string>> [userId] => catatan unik dari target cabang */
    private function branchTargetNotes(
        Carbon $month,
        string $role,
        Collection $users,
        array $foBranchMap,
        array $managedByUser
    ): array {
        if (! in_array($role, ['fo', 'manager', 'korwil'], true)) {
            return [];
        }

        $branchIdsByUser = [];
        $allBranchIds = [];

        foreach ($users as $user) {
            if ($role === 'fo') {
                $bid = $foBranchMap[$user->id] ?? null;
                $ids = $bid ? [(int) $bid] : [];
            } else {
                $ids = array_values(array_unique(array_map('intval', $managedByUser[$user->id] ?? [])));
            }

            $branchIdsByUser[$user->id] = $ids;
            foreach ($ids as $id) {
                $allBranchIds[$id] = true;
            }
        }

        if (empty($allBranchIds)) {
            return [];
        }

        $notesByBranch = ReportTarget::where('period_month', $month->copy()->startOfMonth()->toDateString())
            ->where('subject_type', 'branch')
            ->whereIn('subject_id', array_keys($allBranchIds))
            ->whereNotNull('note')
            ->get(['subject_id', 'note'])
            ->groupBy('subject_id')
            ->map(fn ($rows) => $rows->pluck('note')->map(fn ($n) => trim((string) $n))->filter()->unique()->values()->all())
            ->all();

        $out = [];
        foreach ($branchIdsByUser as $userId => $ids) {
            $collected = [];
            foreach ($ids as $bid) {
                foreach ($notesByBranch[$bid] ?? [] as $text) {
                    $collected[] = $text;
                }
            }
            if ($collected) {
                $out[$userId] = array_values(array_unique($collected));
            }
        }

        return $out;
    }
}
