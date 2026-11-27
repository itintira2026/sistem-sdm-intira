<?php

namespace App\Http\Controllers;

use App\Models\TaskEntry;
use App\Services\TaskEntryPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TaskSupervisorController extends Controller
{
    public function index(Request $request, TaskEntryPolicy $policy)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:120',
            'division_id' => 'nullable|integer',
            'branch_id' => 'nullable|integer',
            'group_by' => 'nullable|in:person,task',
        ]);

        $candidates = TaskEntry::with('taskAssignee.task.division', 'taskAssignee.user.roles', 'taskAssignee.user.branches', 'taskAssignee.user.managedBranches', 'attachments')
            ->where('validation_status', 'pending')->whereHas('taskAssignee.task', fn ($q) => $q->where('input_by', 'supervisor')->where('has_weight', true))
            ->where(fn ($q) => $q->whereDate('entry_date', today())->orWhereNull('entry_date'))->get()
            ->filter(fn ($entry) => $policy->canFill(Auth::user(), $entry))->values();

        $branches = $candidates->flatMap(fn ($e) => $e->taskAssignee->user->branches->merge($e->taskAssignee->user->managedBranches))->unique('id')->sortBy('name')->values();
        $divisions = $candidates->map(fn ($e) => $e->taskAssignee->task->division)->filter()->unique('id')->sortBy('name')->values();

        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $entries = $candidates
            ->when($search !== '', fn ($rows) => $rows->filter(fn ($entry) => str_contains(mb_strtolower($entry->taskAssignee->user->name), $search)
                || str_contains(mb_strtolower($entry->taskAssignee->task->title), $search)))
            ->when(! empty($filters['division_id']), fn ($rows) => $rows->filter(fn ($entry) => (int) $entry->taskAssignee->task->division_scope === (int) $filters['division_id']))
            ->when(! empty($filters['branch_id']), fn ($rows) => $rows->filter(fn ($entry) => $entry->taskAssignee->user->branches->contains('id', (int) $filters['branch_id'])
                || $entry->taskAssignee->user->managedBranches->contains('id', (int) $filters['branch_id'])))
            ->values();

        $groupBy = $filters['group_by'] ?? 'person';
        $groups = $entries
            ->groupBy(fn ($entry) => $groupBy === 'person' ? 'person-'.$entry->taskAssignee->user_id : 'task-'.$entry->taskAssignee->task_id)
            ->map(function ($rows, $key) use ($groupBy) {
                $first = $rows->first();
                $worker = $first->taskAssignee->user;
                $task = $first->taskAssignee->task;

                return [
                    'key' => $key,
                    'label' => $groupBy === 'person' ? $worker->name : $task->title,
                    'subtitle' => $groupBy === 'person'
                        ? $worker->getRoleNames()->implode(', ')
                        : ($task->division?->name ?? 'Tanpa divisi'),
                    'entries' => $rows,
                ];
            })->values();

        return view('task-entries.supervisor', compact('entries', 'branches', 'divisions', 'groups', 'groupBy', 'filters'));
    }

    public function store(\Illuminate\Http\Request $request, \App\Services\TaskEntrySubmissionService $submissions)
    {
        $validated = $request->validate([
            'entries' => 'required|array',
            'selected_count' => 'required|integer|between:1,100',
            'search' => 'nullable|string|max:120',
            'division_id' => 'nullable|integer',
            'branch_id' => 'nullable|integer',
            'group_by' => 'nullable|in:person,task',
        ]);
        $rows = collect($request->input('entries'))->filter(fn ($row) => is_array($row) && ! empty($row['result']))->all();
        if (! $rows || count($rows) !== (int) $request->input('selected_count') || count($rows) > 100 || collect(array_keys($rows))->contains(fn ($id) => ! ctype_digit((string) $id))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['entries' => 'Pilih 1 sampai 100 penilaian sebelum submit.']);
        }
        $saved = $submissions->submitMany(Auth::user(), $rows, $request->file('entries', []));

        $returnFilters = collect($validated)->only('search', 'division_id', 'branch_id', 'group_by')->all();

        return redirect()->route('tasks.supervisor', array_filter($returnFilters, fn ($value) => $value !== null && $value !== ''))
            ->with('success', count($saved).' penilaian tersimpan.');
    }
}
