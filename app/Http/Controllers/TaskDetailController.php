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

    public function show(Task $task, TaskProgressService $progressService, Request $request)
    {
        $user = Auth::user();
        $this->authorizeView($user, $task);
        $delegations = app(\App\Services\TaskDelegationService::class);

        // $task->load(['creator', 'division', 'referenceTask', 'assignees.user']);

        // $assigneesData = $task->assignees->map(function ($assignee) use ($progressService) {
        //     return [
        //         'assignee' => $assignee,
        //         'percentage' => $progressService->currentPercentage($assignee),
        //         'entries' => $assignee->entries()->orderBy('entry_date')->get(),
        //     ];
        // });

        $task->load(['creator', 'division', 'referenceTask']);

        // Yang boleh lihat SEMUA assignee: superadmin, pembuat tugas, dan atasan.
        // Selain itu (assignee biasa) cuma lihat dirinya sendiri.
        $canSeeAll = $user->hasRole('superadmin')
            || $task->created_by === $user->id
            || $user->hasAnyRole(self::BROAD_VIEW_ROLES);

        $request->validate(['search'=>'nullable|string|max:120','role'=>'nullable|in:fo,manager,korwil,staff,kadiv']);
        $assigneesQuery = $task->assignees()->when(! $canSeeAll, fn ($q) => $q->where('user_id',$user->id))
            ->whereHas('user', function ($q) use ($request) {
                if ($request->filled('search')) \App\Support\TextSearch::apply($q,$request->search,['name']);
                \App\Support\TaskPeople::filterRole($q,$request->query('role'));
            });
        if ($task->task_delegation_id && $delegations->isDelegate($user)) {
            $assigneesQuery->whereIn('user_id', $delegations->foQuery($user)->select('users.id'));
        }
        $assignees = $assigneesQuery->with(['user.roles','entries.attachments','entries.corrections'])->orderBy('id')->paginate(15)->withQueryString();
        $progressService->preloadCalendar($task);
        $visibleAssignees = $assignees->getCollection();
        foreach ($visibleAssignees as $assignee) $assignee->setRelation('task',$task);

        $assigneesData = $visibleAssignees->map(function ($assignee) use ($progressService) {
            return [
                'assignee' => $assignee,
                'percentage' => $progressService->currentPercentage($assignee),
                'entries' => $assignee->entries,
            ];
        })->values();
        // dd($assigneesData);
        return view('tasks.show', [
            'task' => $task,
            'assigneesData' => $assigneesData,
            'assignees' => $assignees,
            'canManage' => $user->hasRole('superadmin') || $task->created_by === $user->id || $delegations->mayManageDelegatedTask($user,$task),
            'canDelete' => ! $delegations->limitedCreator($user,$task) && ($user->hasRole('superadmin') || $task->created_by === $user->id || $delegations->mayManageDelegatedTask($user,$task)),
        ]);
    }

    public function edit(Task $task)
    {
        $this->authorizeManage(Auth::user(), $task);
        if (app(\App\Services\TaskDelegationService::class)->limitedCreator(Auth::user(),$task)) return view('tasks.edit-delegated',compact('task'));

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
        $delegations = app(\App\Services\TaskDelegationService::class);
        if ($delegations->limitedCreator(Auth::user(),$task)) {
            abort_if(array_diff(array_keys($request->all()), ['title','description','_token','_method']),403,'Delegasi hanya mengizinkan edit judul/deskripsi. Bobot diubah melalui Bobot Personal.');
            $data = $request->validate(['title'=>'required|string|max:255','description'=>'nullable|string']);
            \Illuminate\Support\Facades\DB::transaction(function () use ($task,$data,$delegations) {
                $delegations->authorize(Auth::user(),$task->period_end->copy()->startOfMonth(),(int)$task->division_scope,$task->assignees()->with('user')->get()->pluck('user'),true);
                app(\App\Services\TaskEditService::class)->update($task,$data);
            });
            return redirect()->route('tasks.show',$task)->with('success','Judul dan deskripsi tersimpan.');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'unit' => 'nullable|string|max:50',
            'tracking_mode' => 'sometimes|required|in:numeric,checklist,text',
            'numeric_scoring' => 'sometimes|required|in:threshold,proportional',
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
        abort_if(app(\App\Services\TaskDelegationService::class)->limitedCreator($user,$task),403,'Penonaktifan tugas dikelola Kadiv atau Superadmin.');

        if (! $user->hasRole('superadmin') && $task->created_by !== $user->id && ! app(\App\Services\TaskDelegationService::class)->mayManageDelegatedTask($user,$task)) {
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

        if ($task->assignees()->where('user_id', $user->id)->exists()) {
            return;
        }

        if ($user->hasAnyRole(self::BROAD_VIEW_ROLES)) {
            return;
        }

        abort(403, 'Anda tidak memiliki akses ke tugas ini.');
    }

    private function authorizeManage(User $user, Task $task): void
    {
        $delegations = app(\App\Services\TaskDelegationService::class);
        if ($delegations->limitedCreator($user,$task)) {
            abort_unless((int)$task->created_by === (int)$user->id,403);
            $delegations->authorize($user,$task->period_end->copy()->startOfMonth(),(int)$task->division_scope);
            return;
        }
        if ($delegations->mayManageDelegatedTask($user,$task)) return;
        if ($user->hasRole('superadmin') || $task->created_by === $user->id) {
            return;
        }

        abort(403, 'Hanya pembuat tugas atau Superadmin yang bisa mengedit tugas ini.');
    }
}
