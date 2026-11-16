<?php

namespace App\Http\Controllers;

use App\Models\TaskEntry;
use App\Services\TaskEntryPolicy;
use App\Services\TaskEntrySubmissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TaskEntryController extends Controller
{
    public function edit(TaskEntry $entry, TaskEntryPolicy $policy)
    {
        abort_unless($policy->canFill(Auth::user(), $entry), 403, 'Isian tidak dapat diubah. Koreksi hanya pada hari yang sama sebelum keputusan.');
        $entry->load('taskAssignee.task', 'taskAssignee.user', 'attachments');

        return view('task-entries.edit', compact('entry'));
    }

    public function update(Request $request, TaskEntry $entry, TaskEntrySubmissionService $submissions)
    {
        $request->validate(['return_context' => 'nullable|in:tasks,history']);
        $submissions->submit(Auth::user(), $entry, $request->input(), $request->file('attachment'));
        $message = 'Isian tersimpan.';
        if ($request->wantsJson()) {
            return response()->json(['message' => $message]);
        }

        $entry->loadMissing('taskAssignee.task');
        if ($request->filled('return_context') && $entry->taskAssignee->user_id === Auth::id()) {
            $period = $entry->taskAssignee->task->period_end;
            $historyUrl = route('tasks.my-kpi', ['tab' => 'history', 'month' => $period->month, 'year' => $period->year, 'assignee' => $entry->task_assignee_id]).'#assignment-'.$entry->task_assignee_id;

            return redirect($request->input('return_context') === 'history' ? $historyUrl : route('tasks.my-tasks'))
                ->with('success', $message)->with('entry_history_url', $historyUrl);
        }

        return redirect()->route('tasks.show', $entry->taskAssignee->task_id)->with('success', $message);
    }
}
