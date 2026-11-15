<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskProgressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Part C4 + C5 — Halaman Detail Tugas, Edit, dan Delete (soft delete).
 *
 * CATATAN OTORISASI (show/view): masih LONGGAR (creator, assignee, atau
 * role manajerial apapun boleh lihat) — filtering presisi per cabang/
 * divisi itu ranahnya Part E3 (drill-down/tim view).
 *
 * Pengaturan inti hanya dapat diubah selama seluruh laporan masih kosong.
 * Riwayat penerima dan penilaian tetap dipertahankan.
 */
class TaskDetailController extends Controller
{
    private const BROAD_VIEW_ROLES = [
        'owner',
        'ketua',
        'direktur_utama',
        'direktur_bisnis',
        'direktur_operasional',
        'kadiv',
        'korwil',
        'manager',
    ];

    public function show(Task $task, TaskProgressService $progressService)
    {
        $user = Auth::user();
        $this->authorizeView($user, $task);

        // $task->load(['creator', 'division', 'referenceTask', 'assignees.user']);

        // $assigneesData = $task->assignees->map(function ($assignee) use ($progressService) {
        //     return [
        //         'assignee' => $assignee,
        //         'percentage' => $progressService->currentPercentage($assignee),
        //         'entries' => $assignee->entries()->orderBy('entry_date')->get(),
        //     ];
        // });

        $task->load(['creator', 'division', 'referenceTask', 'assignees.user']);

        // Yang boleh lihat SEMUA assignee: superadmin, pembuat tugas, dan atasan.
        // Selain itu (assignee biasa) cuma lihat dirinya sendiri.
        $canSeeAll = $user->hasRole('superadmin')
            || $task->created_by === $user->id
            || $user->hasAnyRole(self::BROAD_VIEW_ROLES);

        $visibleAssignees = $canSeeAll
            ? $task->assignees
            : $task->assignees->where('user_id', $user->id);

        $assigneesData = $visibleAssignees->map(function ($assignee) use ($progressService) {
            return [
                'assignee' => $assignee,
                'percentage' => $progressService->currentPercentage($assignee),
                'entries' => $assignee->entries()->orderBy('entry_date')->get(),
            ];
        })->values();
        // dd($assigneesData);
        return view('tasks.show', [
            'task' => $task,
            'assigneesData' => $assigneesData,
            'canManage' => $user->hasRole('superadmin') || $task->created_by === $user->id,
        ]);
    }

    public function edit(Task $task)
    {
        $this->authorizeManage(Auth::user(), $task);

        return view('tasks.edit', [
            'task' => $task,
            'divisions' => Division::orderBy('name')->get(),
            'previousTasks' => Task::where('id', '!=', $task->id)->latest()->limit(20)->get(),
            'coreLockReason' => app(\App\Services\TaskEditService::class)->lockReason($task),
        ]);
    }

    public function update(Request $request, Task $task)
    {
        $this->authorizeManage(Auth::user(), $task);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'unit' => 'nullable|string|max:50',
            'tracking_mode' => 'sometimes|required|in:numeric,checklist',
            'unit_type' => 'sometimes|required|in:number,currency,percent',
            'repeat_mode' => 'sometimes|required|in:once,daily_split,cumulative',
            'input_by' => 'sometimes|required|in:self,supervisor',
            'attachment_policy' => 'sometimes|required|in:none,optional,required',
            'period_start' => 'sometimes|required|date',
            'period_end' => 'sometimes|required|date|after_or_equal:'.($request->has('period_start') ? 'period_start' : ($task->period_start?->toDateString() ?? '1900-01-01')),
            'division_scope' => 'required|exists:divisions,id' . ($task->division_scope ? '|in:' . $task->division_scope : ''),
            'default_weight' => 'nullable|numeric|decimal:0,2|gt:0|max:100',
            'reference_task_id' => 'nullable|exists:tasks,id',
        ]);

        app(\App\Services\TaskEditService::class)->update($task, $validated);

        return redirect()->route('tasks.show', $task->id)->with('success', 'Tugas berhasil diperbarui.');
    }

    public function destroy(Task $task)
    {
        $user = Auth::user();

        if (! $user->hasRole('superadmin') && $task->created_by !== $user->id) {
            abort(403, 'Hanya pembuat tugas atau Superadmin yang bisa menghapus tugas ini.');
        }

        if ($task->has_weight) app(\App\Services\KpiCompositionService::class)->assertEditable($task->period_end->copy()->startOfMonth());
        $task->delete(); // soft delete

        return redirect()->route('dashboard')->with('success', 'Tugas berhasil dihapus (soft delete).');
    }

    private function authorizeView(User $user, Task $task): void
    {
        if ($user->hasRole('superadmin')) {
            return;
        }

        if ($task->created_by === $user->id) {
            return;
        }

        if ($task->assignees->contains('user_id', $user->id)) {
            return;
        }

        if ($user->hasAnyRole(self::BROAD_VIEW_ROLES)) {
            return;
        }

        abort(403, 'Anda tidak memiliki akses ke tugas ini.');
    }

    private function authorizeManage(User $user, Task $task): void
    {
        if ($user->hasRole('superadmin') || $task->created_by === $user->id) {
            return;
        }

        abort(403, 'Hanya pembuat tugas atau Superadmin yang bisa mengedit tugas ini.');
    }
}
