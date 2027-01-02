<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskEntry;
use App\Models\User;
use App\Services\TaskAssignmentPermissionService;
use App\Services\TaskSplitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Part C1 — Form bikin Tugas KPI (has_weight selalu true di sini).
 * Tugas Tambahan (self-record) punya controller/form SENDIRI (Part C2),
 * TIDAK lewat sini sama sekali.
 */
class TaskController extends Controller
{
    public function __construct(
        private TaskAssignmentPermissionService $permissionService,
        private TaskSplitService $splitService,
    ) {}

    public function create()
    {
        $user = Auth::user();
        $delegations = app(\App\Services\TaskDelegationService::class);
        $delegatedDivisions = $delegations->isDelegate($user) ? $delegations->grants($user)->pluck('division_id') : null;
        $eligibleAssignees = $this->permissionService->eligibleAssignees($user)->with('roles', 'branches', 'division')->orderBy('name')->get();

        if ($eligibleAssignees->isEmpty()) {
            abort(403, 'Role Anda tidak memiliki hak untuk assign Tugas KPI ke siapapun.');
        }

        $previousTasks = Task::where('created_by', $user->id)
            ->where('has_weight', true)
            ->latest()
            ->limit(20)
            ->get(['id', 'title']);

        return view('tasks.create', [
            'eligibleAssignees' => $eligibleAssignees,
            'delegatedMonths' => $delegatedDivisions !== null ? $delegations->grants($user)->get()->map(fn($g)=>['division'=>(string)$g->division_id,'month'=>$g->period_month->format('Y-m')])->values() : collect(),
            'divisions' => Division::when($delegatedDivisions !== null, fn($q)=>$q->whereIn('id',$delegatedDivisions))->when($user->hasRole('kadiv') && !$user->hasRole('superadmin'), fn($q) => $q->where('id', $user->division_id))->orderBy('name')->get(),
            'branches' => \App\Models\Branch::orderBy('name')->get(),
            'previousTasks' => $previousTasks,
        ]);
    }

    public function weightGuidance(Request $request)
    {
        $data = $request->validate([
            'period_end' => 'required|date_format:Y-m-d',
            'division_scope' => 'required|integer|exists:divisions,id',
            'assignee_ids' => 'required|array|min:1',
            'assignee_ids.*' => 'required|integer|distinct',
        ]);
        $actor = Auth::user();
        abort_if($actor->hasRole('kadiv') && ! $actor->hasRole('superadmin')
            && (int) $data['division_scope'] !== (int) $actor->division_id, 403);
        if (app(\App\Services\TaskDelegationService::class)->isDelegate($actor)) return $this->weightPlan($request, app(\App\Services\TaskWeightPlanService::class));
        $people = $this->permissionService->eligibleAssignees($actor)->with('roles')->whereIn('id', $data['assignee_ids'])->get();
        abort_unless($people->count() === count($data['assignee_ids']), 403);
        $service = app(\App\Services\KpiCompositionService::class);
        $month = \Carbon\Carbon::parse($data['period_end'])->startOfMonth();
        $division = Division::findOrFail($data['division_scope']);
        $divisionKey = config("daily_report_fo.division_aliases.{$division->code}") ?? $division->code;
        $subjects = $people->groupBy(fn ($person) => $service->subject($service->role($person) ?? 'unknown', $person));
        $settings = \App\Models\KpiComposition::whereIn('subject_key', $subjects->keys())
            ->whereDate('period_month', $month->toDateString())->get()->groupBy('subject_key');
        $labels = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil', 'staff' => 'Staff', 'kadiv' => 'Kadiv'];
        $assignments = TaskAssignee::with('task.division')->whereIn('user_id', $people->pluck('id'))
            ->whereNull('finalized_at')->whereHas('task', fn ($q) => $q->where('has_weight', true)->where('status', 'active')
                ->whereDate('period_end', '>=', $month->toDateString())
                ->whereDate('period_end', '<=', $month->copy()->endOfMonth()->toDateString()))->get()->groupBy('user_id');
        $budgets = $people->map(function ($person) use ($settings, $divisionKey, $service, $labels, $assignments) {
            $role = $service->role($person);
            $subject = $service->subject($role ?? 'unknown', $person);
            $rows = $settings->get($subject, collect());
            $setting = $rows->firstWhere('division', $divisionKey);
            $tasks = $assignments->get($person->id, collect());
            if ($rows->isNotEmpty()) {
                $tasks = $tasks->filter(function ($assignment) use ($divisionKey) {
                    $code = $assignment->task->division?->code;

                    return (config("daily_report_fo.division_aliases.{$code}") ?? $code) === $divisionKey;
                });
            }

            return [
                'key' => (string) $person->id,
                'label' => ($labels[$role] ?? 'Penerima').' - '.$person->name,
                'status' => $rows->isEmpty() ? 'legacy' : ($setting ? 'configured' : 'missing'),
                'task_percent' => $setting?->task_percent,
                'result_percent' => $setting ? 100 - $setting->task_percent : null,
                'target_percent' => $rows->isEmpty() ? 100 : $setting?->task_percent,
                'existing_weight' => (float) $tasks->sum('weight_percent'),
                'unweighted_count' => $tasks->whereNull('weight_percent')->count(),
            ];
        })->values();

        return response()->json(['month' => $month->translatedFormat('F Y'), 'division' => $division->name, 'budgets' => $budgets]);
    }

    public function weightPlan(Request $request, \App\Services\TaskWeightPlanService $service)
    {
        $data = $request->validate([
            'period_end' => 'required|date_format:Y-m-d',
            'division_scope' => 'required|integer|exists:divisions,id',
            'assignee_ids' => 'required|array|min:1',
            'assignee_ids.*' => 'required|integer|distinct',
        ]);
        $preview = $service->preview($request->user(), $data['assignee_ids'], (int) $data['division_scope'], \Carbon\Carbon::parse($data['period_end'])->startOfMonth());
        foreach ($preview['groups'] as &$group) {
            unset($group['_assignments']);
        }

        return response()->json($preview);
    }

    public function searchTemplates(Request $request)
    {
        $validated = $request->validate([
            'q' => 'required|string|min:2|max:255',
        ]);

        $tasks = Task::where('created_by', Auth::id())
            ->where('has_weight', true)
            ->where('title', 'like', $validated['q'] . '%')
            ->latest()
            ->limit(20)
            ->get(['id', 'title', 'created_at']);

        return response()->json([
            'data' => $tasks->map(fn($task) => [
                'id' => $task->id,
                'title' => $task->title,
                'created_at' => $task->created_at->format('d M Y'),
            ]),
        ]);
    }

    public function template(Task $task)
    {
        $task = Task::where('created_by', Auth::id())
            ->where('has_weight', true)
            ->findOrFail($task->id);

        return response()->json([
            'data' => $task->only([
                'title',
                'description',
                'tracking_mode',
                'numeric_scoring',
                'unit',
                'unit_type',
                'repeat_mode',
                'division_scope',
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $this->normalizeCreationPeriod($request);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'tracking_mode' => 'required|in:numeric,checklist,text',
            'numeric_scoring' => 'sometimes|required|in:threshold,proportional',
            'unit' => 'nullable|string|max:50',
            'unit_type' => 'required|in:number,currency,percent', // BARU
            'repeat_mode' => 'required|in:once,daily_split,cumulative',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'reference_task_id' => 'nullable|exists:tasks,id',
            'division_scope' => 'required|exists:divisions,id',
            'input_by' => 'required|in:self,supervisor',
            'attachment_policy' => 'required|in:none,optional,required',
            'default_weight' => 'required|numeric|decimal:0,2|gt:0|max:100',
            'assignee_ids' => 'required|array|min:1',
            'assignee_ids.*' => 'distinct|exists:users,id',
            'individual_targets' => 'nullable|array',
            'individual_targets.*' => 'nullable|numeric|min:0',
            'weight_plan' => 'nullable|string|max:200000',
        ]);

        if ($user->hasRole('kadiv') && !$user->hasRole('superadmin')) {
            abort_unless((int) $validated['division_scope'] === (int) $user->division_id, 403, 'Tugas wajib memakai divisi Anda.');
        }
        app(\App\Services\KpiCompositionService::class)->assertEditable(\Carbon\Carbon::parse($validated['period_end'])->startOfMonth());

        // BARU: satuan persen -> target tidak boleh > 100
        if (
            $validated['unit_type'] === 'percent'
            && collect($validated['individual_targets'] ?? [])
            ->contains(fn($t) => $t !== null && (float) $t > 100)
        ) {
            return back()->withInput()->with('error', 'Target dengan satuan persen tidak boleh lebih dari 100.');
        }

        // Cek permission SEMUA assignee dulu SEBELUM nyimpen apapun —
        // kalau ada 1 aja yang gagal, seluruh request ditolak.
        $assignees = User::with('roles')->whereIn('id', $validated['assignee_ids'])->get()->keyBy('id');

        if (in_array($validated['tracking_mode'], ['checklist', 'text'], true) && $validated['repeat_mode'] === 'cumulative') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'repeat_mode' => 'Checklist dan Teks menggunakan mode Harian atau Sekali selesai. Mode Kumulatif memerlukan capaian numerik.',
            ]);
        }

        $validated['numeric_scoring'] = $validated['tracking_mode'] === 'numeric' && $validated['repeat_mode'] !== 'cumulative'
            ? ($validated['numeric_scoring'] ?? 'threshold') : 'threshold';
        if ($validated['numeric_scoring'] === 'proportional') {
            foreach ($validated['assignee_ids'] as $id) {
                if (round((float) ($validated['individual_targets'][$id] ?? 0),2) <= 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["individual_targets.{$id}" => 'Penilaian proporsional wajib memiliki target lebih dari nol untuk setiap penerima.']);
                }
            }
        }

        $delegations = app(\App\Services\TaskDelegationService::class);
        $delegated = $delegations->isDelegate($user);
        if ($delegated) $delegations->authorize($user, \Carbon\Carbon::parse($validated['period_end'])->startOfMonth(), (int)$validated['division_scope'], $assignees);

        foreach ($validated['assignee_ids'] as $assigneeId) {
            $assignee = $assignees->get((int) $assigneeId);

            if (! $assignee) {
                return back()->withInput()->with('error', 'Assignee tidak ditemukan.');
            }

            if (! $delegated && ! $this->permissionService->canAssign($user, $assignee)) {
                $reason = $this->permissionService->denialReason($user, $assignee);

                return back()->withInput()->with('error', "Gagal assign ke {$assignee->name}: {$reason}");
            }
        }

        $task = DB::transaction(function () use ($validated, $user) {
            $weights = app(\App\Services\TaskWeightPlanService::class);
            $weightChanges = $weights->prepare($user, $validated);
            $grant = app(\App\Services\TaskDelegationService::class)->isDelegate($user)
                ? app(\App\Services\TaskDelegationService::class)->authorize($user, \Carbon\Carbon::parse($validated['period_end'])->startOfMonth(), (int)$validated['division_scope'], User::whereIn('id',$validated['assignee_ids'])->get(), true) : null;
            $task = Task::create([
                'task_delegation_id' => $grant?->id,
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'tracking_mode' => $validated['tracking_mode'],
                'numeric_scoring' => $validated['numeric_scoring'],
                'unit' => $validated['unit'] ?? null,
                'unit_type' => $validated['unit_type'], // BARU
                'has_weight' => true,
                'input_by' => $validated['input_by'],
                'attachment_policy' => $validated['attachment_policy'],
                'default_weight' => $validated['default_weight'],
                'repeat_mode' => $validated['repeat_mode'],
                'period_start' => $validated['period_start'],
                'period_end' => $validated['period_end'],
                'reference_task_id' => $validated['reference_task_id'] ?? null,
                'created_by' => $user->id,
                'division_scope' => $validated['division_scope'] ?? null,
                'status' => 'active',
            ]);

            foreach ($validated['assignee_ids'] as $assigneeId) {
                $taskAssignee = TaskAssignee::create([
                    'task_id' => $task->id,
                    'user_id' => $assigneeId,
                    'individual_target' => $validated['individual_targets'][$assigneeId] ?? null,
                    'weight_percent' => $validated['default_weight'],
                ]);

                if ($task->repeat_mode === 'daily_split') {
                    $this->splitService->generateEntriesFor($taskAssignee);
                } else {
                    // once / cumulative -> 1 entry, entry_date null
                    TaskEntry::create([
                        'task_assignee_id' => $taskAssignee->id,
                        'validation_status' => 'pending',
                    ]);
                }
            }

            $weights->apply($user, $task, $weightChanges);

            return $task;
        });

        return redirect()->route('tasks.show', $task)->with('success', 'Tugas dan bobot default berhasil diberikan kepada seluruh penerima.');
    }

    private function normalizeCreationPeriod(Request $request): void
    {
        $dates = $request->validate([
            'kpi_month' => 'required|date_format:Y-m',
            'repeat_mode' => 'required|in:once,daily_split,cumulative',
            'task_date' => 'exclude_unless:repeat_mode,once|required|date_format:Y-m-d',
            'period_start' => 'exclude_if:repeat_mode,once|required|date_format:Y-m-d',
            'period_end' => 'exclude_if:repeat_mode,once|required|date_format:Y-m-d|after_or_equal:period_start',
        ]);
        $once = $dates['repeat_mode'] === 'once';
        $start = $once ? $dates['task_date'] : $dates['period_start'];
        $end = $once ? $dates['task_date'] : $dates['period_end'];
        $errors = [];
        $period = $once ? ['task_date' => $start] : ['period_start' => $start, 'period_end' => $end];
        foreach ($period as $key => $date) {
            if (substr($date, 0, 7) !== $dates['kpi_month']) {
                $errors[$key] = 'Tanggal tugas harus berada di dalam Bulan KPI yang dipilih.';
            }
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
        $request->merge(['period_start' => $start, 'period_end' => $end]);
    }

    public function assigneesWeightStatus(Task $task)
    {
        return redirect()->route('tasks.show', $task);
    }
}
