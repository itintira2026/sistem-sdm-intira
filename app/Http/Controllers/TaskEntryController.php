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
        $submissions->submit(Auth::user(), $entry, $request->input(), $request->file('attachment'));
        $message = 'Isian tersimpan.';
        if ($request->wantsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('tasks.show', $entry->taskAssignee->task_id)->with('success', $message);
    }
}
