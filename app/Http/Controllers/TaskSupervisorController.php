<?php

namespace App\Http\Controllers;

use App\Models\TaskEntry;
use App\Services\TaskEntryPolicy;
use Illuminate\Support\Facades\Auth;

class TaskSupervisorController extends Controller
{
    public function index(TaskEntryPolicy $policy)
    {
        $entries = TaskEntry::with('taskAssignee.task', 'taskAssignee.user.branches', 'attachments')
            ->where('validation_status', 'pending')->whereHas('taskAssignee.task', fn ($q) => $q->where('input_by', 'supervisor')->where('has_weight', true))
            ->where(fn ($q) => $q->whereDate('entry_date', today())->orWhereNull('entry_date'))->get()
            ->filter(fn ($entry) => $policy->canFill(Auth::user(), $entry));

        $branches = $entries->flatMap(fn ($e) => $e->taskAssignee->user->branches)->unique('id')->sortBy('name')->values();

        return view('task-entries.supervisor', compact('entries', 'branches'));
    }

    public function store(\Illuminate\Http\Request $request, \App\Services\TaskEntrySubmissionService $submissions)
    {
        $request->validate(['entries' => 'required|array', 'selected_count' => 'required|integer|between:1,100']);
        $rows = collect($request->input('entries'))->filter(fn ($row) => is_array($row) && ! empty($row['result']))->all();
        if (! $rows || count($rows) !== (int) $request->input('selected_count') || count($rows) > 100 || collect(array_keys($rows))->contains(fn ($id) => ! ctype_digit((string) $id))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['entries' => 'Pilih 1 sampai 100 penilaian sebelum submit.']);
        }
        $saved = $submissions->submitMany(Auth::user(), $rows, $request->file('entries', []));

        return redirect()->route('tasks.supervisor')->with('success', count($saved).' penilaian tersimpan.');
    }
}
