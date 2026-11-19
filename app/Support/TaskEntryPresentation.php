<?php

namespace App\Support;

use App\Models\TaskEntry;

class TaskEntryPresentation
{
    public static function status(TaskEntry $entry): array
    {
        if ($entry->validation_status === null) {
            return ['Tercatat', 'neutral'];
        }
        if ($entry->validation_status === 'approved') {
            return ['Diterima', 'success'];
        }
        if ($entry->validation_status === 'rejected') {
            return ['Tidak diterima', 'danger'];
        }
        if ($entry->hasSubmittedValue() || $entry->submitted_at || $entry->validation_status === 'checked') {
            return ['Menunggu keputusan', 'warning'];
        }
        $task = $entry->taskAssignee->task;
        $date = $entry->entry_date;
        if (($date && $date->gt(today())) || (! $date && $task->period_start?->gt(today()))) {
            return ['Belum jadwal', 'neutral'];
        }
        if (($date && $date->lt(today())) || (! $date && $task->period_end?->lt(today()))) {
            return ['Terlewat', 'danger'];
        }

        return [($task->input_by ?? 'self') === 'supervisor' ? 'Menunggu isian atasan' : 'Belum diisi', 'neutral'];
    }
}
