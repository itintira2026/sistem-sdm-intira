<?php

namespace App\Services;

use App\Models\TaskAssignee;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PersonalTaskWeightService
{
    /** Aggregate visible candidates in a bounded number of queries, without hydrating their tasks. */
    public function summaries(Collection $people, User $actor, Carbon $month, ?int $divisionId = null): Collection
    {
        if ($people->isEmpty()) {
            return collect();
        }
        $groups = DB::table('task_assignees as a')->join('tasks as t', 't.id', '=', 'a.task_id')->leftJoin('divisions as d', 'd.id', '=', 't.division_scope')
            ->whereIn('a.user_id', $people->pluck('id'))->whereNull('a.finalized_at')->whereNull('t.deleted_at')->where('t.status', 'active')->where('t.has_weight', true)
            ->where('t.period_end', '>=', $month->toDateString())->where('t.period_end', '<', $month->copy()->addMonth()->toDateString())
            ->selectRaw('a.user_id, t.division_scope, d.code, COUNT(*) as jumlah, SUM(COALESCE(a.weight_percent,0)) as total, SUM(CASE WHEN a.weight_percent IS NULL THEN 1 ELSE 0 END) as belum_diatur')
            ->groupBy('a.user_id', 't.division_scope', 'd.code')->get()->groupBy('user_id');
        $compositions = app(KpiCompositionService::class);
        $keys = $people->map(fn ($person) => $compositions->subject($compositions->role($person) ?? 'unknown', $person))->unique();
        $settings = \App\Models\KpiComposition::whereIn('subject_key', $keys)->whereDate('period_month', $month->toDateString())->get()->groupBy('subject_key');

        return $people->mapWithKeys(function ($person) use ($groups, $actor, $settings, $compositions, $month, $divisionId) {
            $all = $groups->get($person->id, collect());
            $owned = $actor->hasRole('kadiv') && ! $actor->hasRole('superadmin') ? $all->where('division_scope', $actor->division_id) : $all;
            if (app(TaskDelegationService::class)->isDelegate($actor)) $owned = $all->where('division_scope', $divisionId);
            $rows = $settings->get($compositions->subject($compositions->role($person) ?? 'unknown', $person), collect())->keyBy('division');
            $expected = 100 - ((float) $all->sum('total') - (float) $owned->sum('total'));
            if ($rows->isNotEmpty()) {
                $expected = 0;
                $divisions = $owned->map(fn ($group) => config('daily_report_fo.division_aliases.'.$group->code) ?? $group->code)->unique();
                foreach ($divisions as $division) {
                    if (! $rows->has($division)) {
                        $expected = null;
                        break;
                    }
                    $expected += $rows[$division]->task_percent;
                }
            }
            if (app(TaskDelegationService::class)->isDelegate($actor) && $rows->isEmpty()) $expected = null;
            $row = (object) ['total' => (float) $owned->sum('total'), 'jumlah' => (int) $owned->sum('jumlah'), 'belum_diatur' => (int) $owned->sum('belum_diatur'), 'expected' => $expected];
            $row->status = ! $row->jumlah ? 'no_tasks' : ($expected === null ? 'missing_composition' : ($row->belum_diatur ? 'unweighted' : (abs($row->total - $expected) < 0.000001 ? 'complete' : 'incomplete')));

            return [$person->id => $row];
        });
    }

    public function assignments(User $user, User $actor, Carbon $month, bool $lock = false, ?int $divisionId = null): Collection
    {
        $query = TaskAssignee::with('task.division')->where('user_id', $user->id)->whereNull('finalized_at')
            ->whereHas('task', function ($q) use ($actor, $month, $divisionId) {
                $q->where('has_weight', true)->where('status', 'active')
                    ->whereDate('period_end', '>=', $month->toDateString())->whereDate('period_end', '<=', $month->copy()->endOfMonth()->toDateString());
                if (app(TaskDelegationService::class)->isDelegate($actor)) $q->where('division_scope', $divisionId ?? 0);
                if ($actor->hasRole('kadiv') && ! $actor->hasRole('superadmin')) {
                    $q->where('division_scope', $actor->division_id);
                }
            });
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    public function budgets(User $user, User $actor, Carbon $month, Collection $assignments, ?int $divisionId = null): array
    {
        if (app(TaskDelegationService::class)->isDelegate($actor)) {
            $preview = app(TaskWeightPlanService::class)->preview($actor, [$user->id], $divisionId ?? 0, $month);
            return [['label'=>$preview['division'], 'expected'=>$preview['groups'][0]['budget'], 'ids'=>$assignments->pluck('id')->all()]];
        }
        $compositions = app(KpiCompositionService::class);
        $settings = $compositions->settings($compositions->subject($compositions->role($user) ?? 'unknown', $user), $month);
        if ($settings->isEmpty()) {
            // Legacy 100% budget: keep other divisions' weights unchanged.
            $outside = TaskAssignee::where('user_id', $user->id)->whereNull('finalized_at')->whereNotIn('id', $assignments->pluck('id'))
                ->whereHas('task', fn ($q) => $q->where('has_weight', true)->where('status', 'active')
                    ->whereDate('period_end', '>=', $month->toDateString())->whereDate('period_end', '<=', $month->copy()->endOfMonth()->toDateString()))->sum('weight_percent');

            return [['label' => 'Tugas (periode tanpa komposisi)', 'expected' => 100 - (float) $outside, 'ids' => $assignments->pluck('id')->all()]];
        }
        $groups = $assignments->groupBy(function ($a) {
            $code = $a->task->division?->code ?? 'lainnya';

            return config("daily_report_fo.division_aliases.{$code}") ?? $code;
        });

        return $groups->map(fn ($items, $division) => [
            'label' => $items->first()->task->division?->name ?? $division,
            'expected' => $settings->get($division)?->task_percent,
            'ids' => $items->pluck('id')->all(),
        ])->values()->all();
    }

    public function save(User $user, User $actor, Carbon $month, array $weights, array $targets, ?int $divisionId = null): void
    {
        DB::transaction(function () use ($user, $actor, $month, $weights, $targets, $divisionId) {
            if (app(TaskDelegationService::class)->isDelegate($actor)) {
                abort_if($targets !== [], 403, 'Delegasi tidak memberikan izin mengubah target personal.');
                app(TaskDelegationService::class)->authorize($actor, $month, $divisionId ?? 0, collect([$user]), true);
            }
            app(KpiCompositionService::class)->assertEditable($month);
            $assignments = $this->assignments($user, $actor, $month, true, $divisionId);
            $ids = $assignments->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $provided = array_map('intval', array_keys($weights));
            sort($provided);
            if (! $ids || $ids !== $provided || array_diff(array_map('intval', array_keys($targets)), $ids)) {
                throw ValidationException::withMessages(['weights' => 'Isi semua tugas yang ditampilkan. Tugas divisi lain atau tugas terkunci tidak boleh diubah.']);
            }
            foreach ($this->budgets($user, $actor, $month, $assignments, $divisionId) as $budget) {
                $total = array_sum(array_intersect_key($weights, array_flip($budget['ids'])));
                if ($budget['expected'] === null || abs($total - $budget['expected']) > 0.000001) {
                    throw ValidationException::withMessages(['weights' => $budget['label'].': total bobot harus sesuai porsi Tugas ('.($budget['expected'] ?? 'komposisi belum diatur').'%).']);
                }
            }
            foreach ($assignments as $a) {
                $effectiveTarget = array_key_exists($a->id, $targets) ? $targets[$a->id] : $a->individual_target;
                if ($a->task->numeric_scoring === 'proportional' && round((float) $effectiveTarget, 2) <= 0) {
                    throw ValidationException::withMessages(['targets' => 'Target tugas proporsional wajib lebih dari nol.']);
                }
                if ($a->task->unit_type === 'percent' && isset($targets[$a->id]) && (float) $targets[$a->id] > 100) {
                    throw ValidationException::withMessages(['targets' => 'Target dengan satuan persen maksimal 100.']);
                }
                $changes = ['weight_percent' => $weights[$a->id]];
                if (array_key_exists($a->id, $targets)) {
                    $changes['individual_target'] = $targets[$a->id];
                }
                if (app(TaskDelegationService::class)->isDelegate($actor) && (string)$a->weight_percent !== (string)$weights[$a->id]) {
                    \App\Models\TaskStatusLog::record($a->task_id, null, 'weight_rebalanced', $a->weight_percent, (string)$weights[$a->id], $actor->id, 'Penyesuaian bobot personal melalui delegasi FO.', $a->id);
                }
                $a->update($changes);
            }
        });
    }
}
