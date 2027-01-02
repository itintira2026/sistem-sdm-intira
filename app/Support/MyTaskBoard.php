<?php

namespace App\Support;

use App\Models\TaskEntry;
use App\Models\TaskAssignee;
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
                $card['rows'] = $historyDates->map(fn ($d) => $this->row($byDate->get($d), $d, $a, $progress))->values();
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
                    $card['rows']->push($this->row($entry, $start === $end ? $start : "$start / $end", $a, $progress));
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

    private function row(?TaskEntry $entry, string $date, TaskAssignee $assignee, TaskProgressService $progress): array
    {
        $status = match ($entry?->validation_status) {
            'approved' => 'Diterima', 'rejected' => 'Tidak diterima',
            default => $this->reported($entry) ? 'Menunggu keputusan' : 'Terlewat',
        };
        $corrected = $status === 'Diterima' && $entry?->corrections?->isNotEmpty();
        $impact = match ($status) {
            'Diterima' => null,
            'Tidak diterima' => 'Tidak menambah progres tugas.',
            'Menunggu keputusan' => 'Belum masuk ke progres tugas; menunggu keputusan atasan.',
            default => null,
        };
        if ($status === 'Diterima') {
            $impact = 'Laporan diterima dan masuk ke progres tugas.';
        }
        if ($corrected) $status = 'Diterima · Dikoreksi';

        $calculation = null;
        if ($entry && $entry->validation_status === 'approved') {
            $task = $assignee->task;
            $numeric = $task->tracking_mode === 'numeric';
            $calculation = [
                'mode' => $task->scoringLabel(),
                'value' => $numeric
                    ? $task->formatValue($entry->value_number)
                    : ($task->tracking_mode === 'text'
                        ? \Illuminate\Support\Str::limit((string) $entry->value_text, 80)
                        : ($entry->value_checklist ? 'Selesai' : 'Tidak selesai')),
                'target' => $numeric ? $task->formatValue($assignee->individual_target) : null,
                'percentage' => $progress->entryPercentage($entry, $assignee),
                'daily' => $task->repeat_mode === 'daily_split',
                'zero_message' => $this->zeroMessage($entry, $assignee),
            ];
        }

        return compact('entry', 'date', 'status', 'impact', 'calculation');
    }

    private function zeroMessage(TaskEntry $entry, TaskAssignee $assignee): ?string
    {
        $task = $assignee->task;
        if ($task->tracking_mode === 'checklist' && $entry->value_checklist !== true) {
            return 'Checklist belum selesai';
        }
        if ($task->tracking_mode === 'text' && ($entry->value_text === null || trim($entry->value_text) === '')) {
            return 'Laporan teks belum diisi';
        }
        if ($task->tracking_mode === 'numeric' && ! $task->usesProportionalScoring()
            && (float) $assignee->individual_target > 0
            && (float) $entry->value_number < (float) $assignee->individual_target) {
            return 'Target belum tercapai';
        }

        return 'Hasil hitung 0%';
    }
}
