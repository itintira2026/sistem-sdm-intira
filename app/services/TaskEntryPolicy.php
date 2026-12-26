<?php

namespace App\Services;

use App\Models\TaskEntry;
use App\Models\User;

class TaskEntryPolicy
{
    public function __construct(private TaskValidationService $validation) {}

    public function canFill(User $actor, TaskEntry $entry): bool
    {
        $a = $entry->taskAssignee;
        $task = $a->task;
        if ($a->finalized_at || $task->status !== 'active') {
            return false;
        }
        if ($entry->validation_status === null) {
            return $a->user_id === $actor->id;
        }
        if ($entry->validation_status !== 'pending') {
            return false;
        }
        $today = now()->toDateString();
        if ($entry->entry_date && $entry->entry_date->toDateString() !== $today) {
            return false;
        }
        if (! $entry->entry_date && ($today < $task->period_start?->toDateString() || $today > $task->period_end?->toDateString())) {
            return false;
        }
        if ($entry->submitted_at && ! $entry->submitted_at->isToday()) {
            return false;
        }
        // For legacy entries without submitted_at, only allow corrections on the last input day.
        if (! $entry->submitted_at && $entry->hasSubmittedValue() && ! $entry->updated_at?->isToday()) {
            return false;
        }

        return ($task->input_by ?? 'self') === 'supervisor'
            ? $this->validation->isEvaluator($actor, $entry)
            : $a->user_id === $actor->id;
    }
}
