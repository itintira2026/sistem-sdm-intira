<?php

namespace App\Http\Controllers;

use App\Models\TaskEntry;
use App\Services\TaskValidationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Part D3 — Halaman "Perlu Saya Approve" (bulk approve, termasuk
 * override Korwil). Query exclude has_weight=false.
 *
 * Status yang di-query mencakup 'pending' JUGA (bukan cuma 'checked') —
 * soalnya Korwil "bebas override kapan saja", termasuk approve entry FO
 * yang belum sempat dicek AM sama sekali.
 */
class TaskApproveQueueController extends Controller
{
    public function index(Request $request, TaskValidationService $validationService)
    {
        $user = Auth::user();
        $filters = $request->validate([
            'search' => 'nullable|string|max:120',
            'division_id' => 'nullable|integer',
            'branch_id' => 'nullable|integer',
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'status' => 'nullable|in:all,pending,checked',
            'group_by' => 'nullable|in:person,task',
            'page' => 'nullable|integer|min:1',
        ]);

        $candidates = TaskEntry::with([
            'taskAssignee.task.division', 'taskAssignee.user.roles', 'taskAssignee.user.branches',
            'taskAssignee.user.managedBranches', 'attachments',
        ])
            ->whereIn('validation_status', ['pending', 'checked'])
            ->whereHas('taskAssignee.task', fn($q) => $q->where('has_weight', true))
            // BARU: assignee yang sudah dibekukan (mutasi jabatan atau
            // dinonaktifkan manual) gak boleh nongol di antrian lagi.
            ->whereHas('taskAssignee', fn($q) => $q->whereNull('finalized_at'))
            ->get();

        $entries = $candidates->filter(fn($entry) => $validationService->canApprove($user, $entry))->values();
        $availableEntries = $entries;

        $branches = $entries->flatMap(function ($entry) {
            $worker = $entry->taskAssignee->user;
            return $worker->branches->merge($worker->managedBranches);
        })->unique('id')->sortBy('name')->values();
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $entries = $entries->filter(fn ($entry) => str_contains(mb_strtolower($entry->taskAssignee->user->name), $needle)
                || str_contains(mb_strtolower($entry->taskAssignee->task->title), $needle));
        }
        if (! empty($filters['division_id'])) {
            $entries = $entries->filter(fn ($entry) => (int) $entry->taskAssignee->task->division_scope === (int) $filters['division_id']);
        }
        if (! empty($filters['month'])) {
            $entries = $entries->filter(fn ($entry) => $entry->taskAssignee->task->period_end?->format('Y-m') === $filters['month']);
        }
        if (! empty($filters['branch_id'])) {
            $entries = $entries->filter(function ($entry) use ($filters) {
                $worker = $entry->taskAssignee->user;
                return $worker->branches->contains('id', (int) $filters['branch_id'])
                    || $worker->managedBranches->contains('id', (int) $filters['branch_id']);
            });
        }
        $queueCounts = [
            'pending' => $entries->where('validation_status', 'pending')->count(),
            'checked' => $entries->where('validation_status', 'checked')->count(),
        ];
        if (($filters['status'] ?? 'all') !== 'all') {
            $entries = $entries->where('validation_status', $filters['status']);
        }
        $groupBy = $filters['group_by'] ?? 'person';
        $entries = $entries->sortBy(function ($entry) use ($groupBy) {
            $groupId = $groupBy === 'person' ? $entry->taskAssignee->user_id : $entry->taskAssignee->task_id;
            $itemId = $groupBy === 'person' ? $entry->taskAssignee->task_id : $entry->taskAssignee->user_id;
            return sprintf('%010d|%010d|%s|%010d', $groupId, $itemId,
                $entry->entry_date?->toDateString() ?? '9999-12-31', $entry->id);
        })->values();

        // Highlight kurang/lebih dari target (logic ada di TaskEntry::compareToTarget)
        $entries = $entries->map(function ($entry) {
            $entry->comparison = $entry->compareToTarget();
            return $entry;
        });

        $perPage = 25;
        $page = (int) ($filters['page'] ?? 1);
        $paginated = new LengthAwarePaginator(
            $entries->forPage($page, $perPage)->values(), $entries->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $divisions = $availableEntries->map(fn ($entry) => $entry->taskAssignee->task->division)
            ->filter()->unique('id')->sortBy('name')->values();

        return view('task-entries.approve-queue', ['entries' => $paginated, 'branches' => $branches, 'divisions' => $divisions, 'groupBy' => $groupBy, 'queueCounts' => $queueCounts]);
    }

    public function bulkApprove(Request $request, TaskValidationService $validationService)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'entry_ids' => 'required|array|min:1',
            'entry_ids.*' => 'exists:task_entries,id',
            'result' => 'required|in:approved,rejected',
            'reason' => 'nullable|string|max:500',
            'corrections' => 'nullable|array',
            'corrections.*' => 'array',
            'corrections.*.enabled' => 'nullable|boolean',
        ]);

        if ($validated['result'] === 'rejected' && empty($validated['reason'])) {
            return back()->with('error', 'Alasan wajib diisi kalau menolak.');
        }

        $entries = TaskEntry::with(['taskAssignee.task', 'taskAssignee.user'])
            ->whereIn('id', $validated['entry_ids'])
            ->get();

        $corrections = collect($request->input('corrections', []))->filter(fn ($row) => ! empty($row['enabled']))->all();
        if (array_diff(array_map('intval', array_keys($corrections)), array_map('intval', $validated['entry_ids']))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['corrections' => 'Pilih laporan yang angkanya akan dikoreksi.']);
        }

        $results = $validationService->bulkApprove($user, $entries, $validated['result'], $validated['reason'] ?? null, $corrections);

        $successCount = collect($results)->where('success', true)->count();
        $failCount = collect($results)->where('success', false)->count();

        if ($failCount > 0) return back()->with('error', collect($results)->where('success', false)->pluck('message')->unique()->implode(' '));
        return back()->with('success', "{$successCount} entry berhasil diproses" . ($failCount > 0 ? ", {$failCount} gagal." : "."));
    }
}
