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
    public function assignments(User $user, User $actor, Carbon $month, bool $lock = false): Collection
    {
        $query = TaskAssignee::with('task.division')->where('user_id', $user->id)->whereNull('finalized_at')
            ->whereHas('task', function ($q) use ($actor, $month) {
                $q->where('has_weight', true)->where('status', 'active')
                    ->whereDate('period_end', '>=', $month->toDateString())->whereDate('period_end', '<=', $month->copy()->endOfMonth()->toDateString());
                if ($actor->hasRole('kadiv') && ! $actor->hasRole('superadmin')) {
                    $q->where('division_scope', $actor->division_id);
                }
            });
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    public function budgets(User $user, User $actor, Carbon $month, Collection $assignments): array
    {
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

    public function save(User $user, User $actor, Carbon $month, array $weights, array $targets): void
    {
        DB::transaction(function () use ($user, $actor, $month, $weights, $targets) {
            app(KpiCompositionService::class)->assertEditable($month);
            $assignments = $this->assignments($user, $actor, $month, true);
            $ids = $assignments->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $provided = array_map('intval', array_keys($weights));
            sort($provided);
            if (! $ids || $ids !== $provided || array_diff(array_map('intval', array_keys($targets)), $ids)) {
                throw ValidationException::withMessages(['weights' => 'Isi semua tugas yang ditampilkan. Tugas divisi lain atau tugas terkunci tidak boleh diubah.']);
            }
            foreach ($this->budgets($user, $actor, $month, $assignments) as $budget) {
                $total = array_sum(array_intersect_key($weights, array_flip($budget['ids'])));
                if ($budget['expected'] === null || abs($total - $budget['expected']) > 0.000001) {
                    throw ValidationException::withMessages(['weights' => $budget['label'].': total bobot harus sesuai porsi Tugas ('.($budget['expected'] ?? 'komposisi belum diatur').'%).']);
                }
            }
            foreach ($assignments as $a) {
                if ($a->task->unit_type === 'percent' && isset($targets[$a->id]) && (float) $targets[$a->id] > 100) {
                    throw ValidationException::withMessages(['targets' => 'Target dengan satuan persen maksimal 100.']);
                }
                $changes = ['weight_percent' => $weights[$a->id]];
                if (array_key_exists($a->id, $targets)) {
                    $changes['individual_target'] = $targets[$a->id];
                }
                $a->update($changes);
            }
        });
    }
}
