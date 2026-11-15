<?php

namespace App\Support;

use App\Models\TaskEntry;
use App\Services\TaskProgressService;
use Illuminate\Support\Collection;

/** Presentation only; existing services retain filling, decisions and scoring. */
class MyTaskBoard
{
    public function build(Collection $assignments, Collection $workingDates, string $today, string $historyMonth, TaskProgressService $progress): array
    {
        $active = collect();
        $upcoming = collect();
        $history = collect();
        $workingDates = $workingDates->unique()->sort()->values();
        foreach ($assignments as $a) {
            $task = $a->task;
            $start = $task->period_start?->toDateString();
            $end = $task->period_end?->toDateString();
            if (! $start || ! $end) {
                continue;
            }
            $locked = $a->isFinalized() || $a->isRemoved() || $task->status !== 'active';
            $entries = $a->entries;
            foreach ($entries as $entry) {
                $entry->setRelation('taskAssignee', $a);
            }
            $card = ['assignee' => $a, 'task' => $task, 'percentage' => $progress->currentPercentage($a), 'entry' => null, 'rows' => collect(), 'schedule' => $start, 'locked' => $locked, 'calendarMissing' => false];
            if ($task->repeat_mode === 'daily_split') {
                $dates = $workingDates->filter(fn ($d) => $d >= $start && $d <= $end)->values();
                $byDate = $entries->filter(fn ($e) => $e->entry_date)->keyBy(fn ($e) => $e->entry_date->toDateString());
                $card['calendarMissing'] = $dates->isEmpty();
                if (! $locked) {
                    $todayEntry = $byDate->get($today);
                    if (($dates->contains($today) && ! $this->reported($todayEntry)) || ($dates->isEmpty() && $start <= $today && $end >= $today)) {
                        $active->push(array_replace($card, ['entry' => $todayEntry]));
                    }
                    $next = $dates->first(fn ($d) => $d > $today);
                    if (($next && $dates->first() > $today) || ($dates->isEmpty() && $start > $today)) {
                        $upcoming->push(array_replace($card, ['schedule' => $next ?? $start]));
                    }
                }
                $cutoff = $a->finalized_at ? min($today, $a->finalized_at->toDateString()) : $today;
                $historyDates = $dates->filter(fn ($d) => $d < $cutoff || ($d === $cutoff && $this->reported($byDate->get($d))))
                    ->merge($byDate->filter(fn ($e, $d) => $d <= $today && $this->reported($e))->keys())->unique()->sortDesc();
                $card['rows'] = $historyDates->map(fn ($d) => $this->row($byDate->get($d), $d))->values();
            } else {
                $entry = $entries->first(fn ($e) => $e->entry_date === null);
                $reported = $this->reported($entry);
                if (! $locked && ! $reported) {
                    if ($start > $today) {
                        $upcoming->push($card);
                    } elseif ($end >= $today) {
                        $active->push(array_replace($card, ['entry' => $entry]));
                    }
                }
                if ($reported || $end < $today) {
                    $card['rows']->push($this->row($entry, $start === $end ? $start : "$start / $end"));
                }
            }
            if (substr($end, 0, 7) === $historyMonth && ($card['rows']->isNotEmpty() || $locked || ($card['calendarMissing'] && $end < $today))) {
                $card['counts'] = $card['rows']->countBy('status');
                $card['sort'] = $card['rows']->map(fn ($r) => $r['entry']?->submitted_at?->toDateString()
                    ?? ($task->repeat_mode === 'daily_split' ? substr($r['date'], 0, 10) : $end))->max() ?? $end;
                $history->push($card);
            }
        }

        return ['active' => $active->sortBy(fn ($r) => $r['task']->period_end->toDateString())->values(), 'upcoming' => $upcoming->sortBy('schedule')->values(), 'history' => $history->sortByDesc('sort')->values()];
    }

    private function reported(?TaskEntry $entry): bool
    {
        return $entry && ($entry->hasSubmittedValue() || $entry->submitted_at || in_array($entry->validation_status, ['approved', 'rejected', 'checked'], true));
    }

    private function row(?TaskEntry $entry, string $date): array
    {
        $status = match ($entry?->validation_status) {
            'approved' => 'Diterima', 'rejected' => 'Tidak diterima',
            default => $this->reported($entry) ? 'Menunggu keputusan' : 'Terlewat',
        };

        return compact('entry', 'date', 'status');
    }
}
