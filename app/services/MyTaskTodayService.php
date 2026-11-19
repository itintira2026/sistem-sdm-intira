<?php

namespace App\Services;

use App\Models\KpiResultSnapshot;
use App\Models\TaskEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MyTaskTodayService
{
    private function reports(User $owner): Builder
    {
        return TaskEntry::query()->join('task_assignees as a', 'a.id', '=', 'task_entries.task_assignee_id')
            ->join('tasks as t', 't.id', '=', 'a.task_id')->where('a.user_id', $owner->id)
            ->where('t.has_weight', true)->whereNull('t.deleted_at')
            ->where(function ($q) {
                $q->whereNotNull('task_entries.value_number')->orWhereNotNull('task_entries.value_checklist')
                    ->orWhereNotNull('task_entries.submitted_at')->orWhereIn('task_entries.validation_status', ['approved', 'rejected', 'checked']);
            });
    }

    public function forOwner(User $owner, Request $request): array
    {
        $today = now()->toDateString();
        $base = $this->reports($owner)->where(function ($q) use ($today) {
            $q->where(fn ($daily) => $daily->where('t.repeat_mode', 'daily_split')->whereDate('task_entries.entry_date', $today))
                ->orWhere(function ($other) use ($today) {
                    $other->where('t.repeat_mode', '!=', 'daily_split')->where(function ($submitted) use ($today) {
                        $submitted->whereDate('task_entries.submitted_at', $today)
                            ->orWhere(fn ($legacy) => $legacy->whereNull('task_entries.submitted_at')->where('task_entries.validation_status', 'pending')
                                ->whereDate('task_entries.updated_at', $today));
                    });
                });
        });
        $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
        foreach ((clone $base)->selectRaw('task_entries.validation_status, COUNT(*) as total')->groupBy('task_entries.validation_status')->get() as $row) {
            $key = in_array($row->validation_status, ['pending', 'checked'], true) ? 'pending' : $row->validation_status;
            if (array_key_exists($key, $counts)) {
                $counts[$key] += (int) $row->total;
            }
        }
        $status = $request->query('today_status', 'all');
        if ($status !== 'all') {
            $base->whereIn('task_entries.validation_status', $status === 'pending' ? ['pending', 'checked'] : [$status]);
        }
        $entries = $base->select('task_entries.*')->with('taskAssignee.task.division')
            ->orderByRaw("CASE WHEN task_entries.validation_status IN ('pending','checked') THEN 0 ELSE 1 END")
            ->orderByRaw('COALESCE(task_entries.submitted_at, task_entries.entry_date, task_entries.created_at) DESC')
            ->orderByDesc('task_entries.id')->paginate(5, ['task_entries.*'], 'today_page', $request->integer('today_page', 1))->withQueryString();
        $lockedMonths = KpiResultSnapshot::whereIn(DB::raw('SUBSTR(period_month,1,7)'), $entries->getCollection()
            ->map(fn ($entry) => $entry->taskAssignee->task->period_end->format('Y-m'))->unique())
            ->pluck('period_month')->map(fn ($date) => substr($date, 0, 7))->unique()->all();

        $previous = $this->reports($owner)->whereIn('task_entries.validation_status', ['pending', 'checked'])
            ->where('t.status', 'active')->whereNull('a.finalized_at')->whereNull('a.removed_reason')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('kpi_result_snapshots as s')
                ->whereRaw('SUBSTR(s.period_month,1,7) = SUBSTR(t.period_end,1,7)'))
            ->where(function ($q) use ($today) {
                $q->where(fn ($daily) => $daily->where('t.repeat_mode', 'daily_split')->whereDate('task_entries.entry_date', '<', $today))
                    ->orWhere(fn ($other) => $other->where('t.repeat_mode', '!=', 'daily_split')->where(function ($submitted) use ($today) {
                        $submitted->whereDate('task_entries.submitted_at', '<', $today)
                            ->orWhere(fn ($legacy) => $legacy->whereNull('task_entries.submitted_at')->whereDate('task_entries.updated_at', '<', $today));
                    }));
            })->selectRaw('SUBSTR(t.period_end,1,7) as kpi_month, COUNT(*) as total')->groupByRaw('SUBSTR(t.period_end,1,7)')->orderBy('kpi_month')->get();

        return ['todayEntries' => $entries, 'todayCounts' => $counts, 'todayStatus' => $status, 'todayLockedMonths' => $lockedMonths, 'previousPending' => $previous];
    }
}
