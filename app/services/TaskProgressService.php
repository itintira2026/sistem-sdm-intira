<?php

namespace App\Services;

use App\Models\PeriodWorkingDay;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskEntry;

/**
 * Scores accepted task reports using the task's saved numeric scoring mode.
 * Daily scores average elapsed working days, with each day capped at 100%.
 * Existing threshold tasks retain their 0/100 achievement rule.
 * Finalized assignments always return their frozen percentage.
 */
class TaskProgressService
{
    private array $workingDates = [];

    public function preloadCalendar(Task $task): void
    {
        if ($task->repeat_mode === 'daily_split' && $task->period_start && $task->period_end) {
            $this->workingDates[$task->period_start->toDateString().'|'.$task->period_end->toDateString()] = PeriodWorkingDay::whereBetween('tanggal', [$task->period_start->toDateString(), $task->period_end->toDateString()])
                ->pluck('tanggal')->map(fn ($date) => $date->format('Y-m-d'));
        }
    }

    /** One source of truth for the score shown in details and used in monthly KPI. */
    public function entryPercentage(TaskEntry $entry, TaskAssignee $assignee): float
    {
        $task = $assignee->task;
        if ($entry->validation_status !== 'approved') {
            return 0.0;
        }
        if ($task->tracking_mode === 'checklist') {
            return $entry->value_checklist === true ? 100.0 : 0.0;
        }
        if ($entry->value_number === null) {
            return 0.0;
        }
        $value = (float) $entry->value_number;
        $target = (float) $assignee->individual_target;
        if ($task->usesProportionalScoring()) {
            return $target > 0 ? max(0, min(100, $value / $target * 100)) : 0.0;
        }

        return ($target <= 0 ? $value > 0 : $value >= $target) ? 100.0 : 0.0;
    }

    public function currentPercentage(TaskAssignee $assignee): float
    {
        $task = $assignee->task;

        // DIUBAH (Part G4): cek finalized_at di ASSIGNEE, bukan status di
        // TASK. Task bisa punya banyak assignee — freeze harus per-orang,
        // bukan ikut membekukan assignee lain di tugas yang sama. Ini juga
        // menyatukan logic dengan KpiSnapshotService yang dari awal sudah
        // pakai pola cek finalized_at doang.
        if ($assignee->finalized_at !== null) {
            return (float) $assignee->final_percentage;
        }

        return match ($task->repeat_mode) {
            'daily_split' => $this->dailySplitPercentage($assignee),
            'cumulative' => $this->cumulativePercentage($assignee),
            'once' => $this->oncePercentage($assignee),
            default => 0.0,
        };
    }

    /**
     * Rumus inti §7. "Hari yang sudah lewat" diambil LANGSUNG dari
     * period_working_days (bukan dari entry_date yang tersimpan di
     * task_entries) — supaya tanggal yang sudah dihapus dari kalender
     * (libur mendadak, §7.2) otomatis dikeluarkan dari pembilang MAUPUN
     * penyebut, tanpa perlu logic tambahan.
     */
    private function dailySplitPercentage(TaskAssignee $assignee): float
    {
        $task = $assignee->task;

        if (! $task->period_start || ! $task->period_end) {
            return 0.0;
        }

        $effectiveEnd = min($task->period_end->toDateString(), now()->toDateString());

        $calendar = $this->workingDates[$task->period_start->toDateString().'|'.$task->period_end->toDateString()] ?? null;
        $elapsedWorkingDays = $calendar ? $calendar->filter(fn ($date) => $date <= $effectiveEnd) : PeriodWorkingDay::whereBetween('tanggal', [
            $task->period_start->toDateString(),
            $effectiveEnd,
        ])
            ->pluck('tanggal')
            ->map(fn ($d) => $d->format('Y-m-d'));

        if ($elapsedWorkingDays->isEmpty()) {
            return 0.0;
        }

        $entries = ($assignee->relationLoaded('entries') ? $assignee->entries : TaskEntry::where('task_assignee_id', $assignee->id)
            ->whereIn('entry_date', $elapsedWorkingDays)
            ->get())
            ->filter(fn ($entry) => $entry->entry_date)
            ->keyBy(fn ($e) => $e->entry_date->format('Y-m-d'));

        $achievedCount = 0;

        foreach ($elapsedWorkingDays as $tanggal) {
            $entry = $entries->get($tanggal);

            // Entry gak ada ATAU belum tercapai -> otomatis gagal (0),
            // gak nambah $achievedCount. Tidak ada fitur "izin" (§7).
            if ($entry) {
                $achievedCount += $this->entryPercentage($entry, $assignee) / 100;
            }
        }

        return ($achievedCount / $elapsedWorkingDays->count()) * 100;
    }

    private function cumulativePercentage(TaskAssignee $assignee): float
    {
        $entry = $assignee->relationLoaded('entries') ? $assignee->entries->first(fn ($entry) => $entry->entry_date === null) : TaskEntry::where('task_assignee_id', $assignee->id)
            ->whereNull('entry_date')
            ->first();

        if (! $entry || $entry->value_number === null) {
            return 0.0;
        }

        // Capaian kumulatif belum dihitung kalau
        // belum di-approve.
        if ($entry->validation_status !== 'approved') {
            return 0.0;
        }

        if (! $assignee->individual_target || (float) $assignee->individual_target <= 0) {
            return 0.0;
        }

        $percentage = ((float) $entry->value_number / (float) $assignee->individual_target) * 100;

        return min(100, $percentage);
    }

    private function oncePercentage(TaskAssignee $assignee): float
    {
        $entry = $assignee->relationLoaded('entries') ? $assignee->entries->first(fn ($entry) => $entry->entry_date === null) : TaskEntry::where('task_assignee_id', $assignee->id)
            ->whereNull('entry_date')
            ->first();

        if (! $entry) {
            return 0.0;
        }

        return $this->entryPercentage($entry, $assignee);
    }
}
