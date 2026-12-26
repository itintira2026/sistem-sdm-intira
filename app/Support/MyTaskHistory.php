<?php

namespace App\Support;

use App\Models\PeriodWorkingDay;
use App\Models\TaskAssignee;
use App\Models\User;
use App\Services\TaskProgressService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** The same reporting timeline as the task board; never creates entries or decisions. */
class MyTaskHistory
{
    public function forUser(User $user, Carbon $month): Collection
    {
        $assignments = TaskAssignee::with(['task.division', 'entries.attachments', 'entries.corrections'])
            ->where('user_id', $user->id)->whereHas('task', fn ($q) => $q->where('has_weight', true)
            ->whereDate('period_end', '>=', $month->toDateString())->whereDate('period_end', '<=', $month->copy()->endOfMonth()->toDateString()))->get();
        $daily = $assignments->filter(fn ($a) => $a->task->repeat_mode === 'daily_split');
        $dates = $daily->isEmpty() ? collect() : PeriodWorkingDay::whereBetween('tanggal', [
            $daily->min(fn ($a) => $a->task->period_start->toDateString()),
            $daily->max(fn ($a) => $a->task->period_end->toDateString()),
        ])->get()->map(fn ($d) => $d->tanggal->toDateString());

        return app(MyTaskBoard::class)->build($assignments, $dates, now()->toDateString(), $month->format('Y-m'), app(TaskProgressService::class))['history'];
    }

    public function filter(Collection $rows, string $search, string $status, ?int $assignee, ?int $divisionId = null): Collection
    {
        $label = ['pending' => 'Menunggu keputusan', 'approved' => 'Diterima', 'rejected' => 'Tidak diterima', 'missed' => 'Terlewat'][$status] ?? null;

        return $rows->filter(fn ($row) => (! $assignee || $row['assignee']->id === $assignee)
                && (! $divisionId || (int) $row['task']->division_scope === $divisionId)
                && ($search === '' || mb_stripos($row['task']->title, $search) !== false))
            ->map(function ($row) use ($label, $status) {
                if ($label) {
                    $row['rows'] = $status === 'approved'
                        ? $row['rows']->filter(fn ($record) => str_starts_with($record['status'], 'Diterima'))->values()
                        : $row['rows']->where('status', $label)->values();
                }
                $row['counts'] = $row['rows']->countBy('status');

                return $row;
            })->filter(fn ($row) => ! $label || $row['rows']->isNotEmpty())->values();
    }
}
