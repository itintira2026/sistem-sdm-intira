<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use App\Services\ELearning\AssignmentService;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\LearningPlayerService;
use App\Services\ELearning\TimezoneResolverService;
use App\Services\ELearning\YoutubeVerificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AssignmentController extends Controller
{
    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly AssignmentService $assignmentService,
        private readonly TimezoneResolverService $timezoneResolver,
        private readonly YoutubeVerificationService $youtubeVerifier,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($this->permissions->canAccessAssignmentWorkspace($user), 403);

        $filters = $request->only(['search', 'status']);
        $baseQuery = $this->assignmentService->sentAssignmentsQuery($user, $filters);

        $waitingReviewCount = (clone $this->assignmentService->sentAssignmentsQuery($user))
            ->where('status', 'waiting_essay_review')
            ->count();

        $assignments = $baseQuery->paginate(15)->withQueryString();

        return view('e-learning.assignments.index', [
            'assignments' => $assignments,
            'filters' => $filters,
            'waitingReviewCount' => $waitingReviewCount,
            'timezoneResolver' => $this->timezoneResolver,
            'permissions' => $this->permissions,
        ]);
    }

    public function show(Request $request, ELearningAssignment $assignment)
    {
        $viewer = $request->user();
        abort_unless($this->permissions->canAccessAssignmentWorkspace($viewer), 403);

        $assignment->load([
            'user',
            'assignable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                ELearningModule::class => [
                    'assessments' => fn ($q) => $q->where('type', 'post_test')->where('is_active', true),
                ],
            ]),
            'parent.assignable',
            'assignedBy',
            'assignedBranch',
        ]);

        abort_unless($this->permissions->canSuperviseAssignment($viewer, $assignment), 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:assigned,pre_test_pending,in_progress,post_test_pending,waiting_essay_review,remedial,passed,failed,excused,overdue'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $batchBaseQuery = ELearningAssignment::query()
            ->where('assignable_type', $assignment->assignable_type)
            ->where('assignable_id', $assignment->assignable_id)
            ->where('module_version', $assignment->module_version);

        if ($assignment->parent_assignment_id !== null) {
            $batchBaseQuery->whereNotNull('parent_assignment_id');
            if ($assignment->parent?->assignable_id) {
                $courseId = $assignment->parent->assignable_id;
                $batchBaseQuery->whereHas('parent', fn (Builder $q) => $q->where('assignable_id', $courseId));
            }
        } else {
            $batchBaseQuery->whereNull('parent_assignment_id');
            if ($assignment->assigned_by_user_id !== null) {
                $batchBaseQuery->where('assigned_by_user_id', $assignment->assigned_by_user_id);
            }
        }

        // Enforce RBAC visibility on batch participants
        if (! $this->permissions->isSuperadminOrHr($viewer) && ! $viewer->hasAnyRole(ELearningPermissionService::TOP_LEADERSHIP_ROLES)) {
            if ($viewer->hasRole('korwil')) {
                $korwilBranches = $viewer->branches()->where('branches.is_active', true)->pluck('branches.id');
                $batchBaseQuery->where(function (Builder $q) use ($viewer, $korwilBranches): void {
                    $q->where('assigned_by_user_id', $viewer->id);
                    if ($korwilBranches->isNotEmpty()) {
                        $q->orWhereIn('assigned_branch_id', $korwilBranches);
                    }
                });
            } elseif ($viewer->hasRole('kadiv')) {
                $divisionId = $viewer->division_id;
                $isOwnerDivisionModule = $assignment->assignable instanceof ELearningModule
                    && $divisionId !== null
                    && (int) $assignment->assignable->owner_division_id === (int) $divisionId;

                if (! $isOwnerDivisionModule) {
                    $batchBaseQuery->where(function (Builder $q) use ($viewer, $divisionId): void {
                        $q->where('assigned_by_user_id', $viewer->id);
                        if ($divisionId !== null) {
                            $q->orWhereHas('user', fn (Builder $uq) => $uq->where('division_id', $divisionId));
                        }
                    });
                }
            }
        }

        // Single-query 6 status KPI pills
        $kpiAgg = (clone $batchBaseQuery)
            ->selectRaw(
                "COUNT(*) as total_count,
                SUM(CASE WHEN status IN ('assigned', 'pre_test_pending') THEN 1 ELSE 0 END) as unstarted_count,
                SUM(CASE WHEN status IN ('in_progress', 'post_test_pending', 'remedial') THEN 1 ELSE 0 END) as learning_count,
                SUM(CASE WHEN status = 'waiting_essay_review' THEN 1 ELSE 0 END) as review_count,
                SUM(CASE WHEN status = 'passed' THEN 1 ELSE 0 END) as passed_count,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count"
            )
            ->toBase()
            ->first();

        $kpis = [
            'total' => (int) ($kpiAgg->total_count ?? 0),
            'unstarted' => (int) ($kpiAgg->unstarted_count ?? 0),
            'learning' => (int) ($kpiAgg->learning_count ?? 0),
            'review' => (int) ($kpiAgg->review_count ?? 0),
            'passed' => (int) ($kpiAgg->passed_count ?? 0),
            'failed' => (int) ($kpiAgg->failed_count ?? 0),
        ];

        $participantQuery = (clone $batchBaseQuery)->with([
            'user.roles',
            'assignedBranch',
            'assignable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                ELearningModule::class => [
                    'assessments' => fn ($q) => $q->where('type', 'post_test')->where('is_active', true),
                ],
            ]),
            'parent.assignable',
            'attempts' => fn ($q) => $q->whereNotNull('submitted_at')
                ->with('assessment')
                ->orderByDesc('attempt_number')
                ->orderByDesc('id'),
        ]);

        if (! empty($filters['branch_id'])) {
            $participantQuery->where('assigned_branch_id', (int) $filters['branch_id']);
        }

        if (! empty($filters['status'])) {
            if ($filters['status'] === 'overdue') {
                $participantQuery->overdue();
            } else {
                $participantQuery->where('status', $filters['status']);
            }
        }

        if (! empty($filters['search'])) {
            $needle = '%'.addcslashes(trim((string) $filters['search']), '%_\\').'%';
            $participantQuery->where(function (Builder $q) use ($needle): void {
                $q->where('participant_name_snapshot', 'like', $needle)
                    ->orWhere('participant_branch_snapshot', 'like', $needle)
                    ->orWhereHas('user', fn (Builder $uq) => $uq->where('name', 'like', $needle));
            });
        }

        $participants = $participantQuery
            ->orderByRaw("CASE
                WHEN status = 'failed' THEN 1
                WHEN status = 'waiting_essay_review' THEN 2
                WHEN status = 'remedial' THEN 3
                WHEN status NOT IN ('passed', 'excused') THEN 4
                ELSE 5
            END ASC")
            ->orderBy('participant_name_snapshot')
            ->paginate(20)
            ->withQueryString();

        $branches = Branch::query()
            ->whereIn('id', (clone $batchBaseQuery)->whereNotNull('assigned_branch_id')->distinct()->pluck('assigned_branch_id'))
            ->orderBy('name')
            ->get();

        $courseContext = $assignment->assignable instanceof ELearningCourse
            ? $assignment->assignable
            : ($assignment->parent?->assignable instanceof ELearningCourse ? $assignment->parent->assignable : null);

        $canAddLateJoiners = $courseContext !== null
            && $courseContext->status === 'published'
            && $this->permissions->canManageCourses($viewer);

        return view('e-learning.assignments.show', [
            'assignment' => $assignment,
            'participants' => $participants,
            'kpis' => $kpis,
            'filters' => $filters,
            'branches' => $branches,
            'courseContext' => $courseContext,
            'canAddLateJoiners' => $canAddLateJoiners,
            'permissions' => $this->permissions,
            'timezoneResolver' => $this->timezoneResolver,
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($this->permissions->canAccessAssignmentWorkspace($user), 403);

        $modules = $this->assignmentService->assignableModules($user);

        $subordinates = $this->permissions->subordinateScope($user)
            ->with(['roles', 'division', 'branches' => fn ($q) => $q->orderBy('branches.id')])
            ->orderBy('name')
            ->get();

        $subordinateMetadata = $subordinates->mapWithKeys(function (User $sub): array {
            $branches = $sub->branches->map(fn ($b): array => [
                'id' => $b->id,
                'name' => $b->name,
                'timezone' => $this->timezoneResolver->resolveForBranch($b),
            ])->values()->all();

            return [
                $sub->id => [
                    'id' => $sub->id,
                    'name' => $sub->name,
                    'username' => (string) $sub->username,
                    'email' => (string) $sub->email,
                    'role' => $sub->getRoleNames()->first() ?? '-',
                    'division_id' => $sub->division_id,
                    'division' => $sub->division?->name,
                    'branch_ids' => $sub->branches->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'requires_explicit_branch' => $this->timezoneResolver->requiresExplicitBranch($sub),
                    'branches' => $branches,
                ],
            ];
        })->all();

        $isKorwilOnly = $user->hasRole('korwil')
            && ! $this->permissions->isSuperadminOrHr($user)
            && ! $user->hasRole('kadiv')
            && ! $user->hasAnyRole(ELearningPermissionService::TOP_LEADERSHIP_ROLES);

        $branches = $isKorwilOnly
            ? $user->branches()->where('branches.is_active', true)->orderBy('name')->get()
            : Branch::query()->where('is_active', true)->orderBy('name')->get();

        $showDivisionFilter = $this->permissions->isSuperadminOrHr($user)
            || $user->hasRole('kadiv')
            || $user->hasAnyRole(ELearningPermissionService::TOP_LEADERSHIP_ROLES);

        $divisions = $showDivisionFilter
            ? Division::query()->orderBy('name')->get()
            : collect();

        $moduleDivisions = $modules
            ->map(fn (ELearningModule $m) => $m->ownerDivision ?? $m->division)
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->values();
        $hasUnassignedDivisionModule = $modules->contains(fn (ELearningModule $m) => ($m->ownerDivision ?? $m->division) === null);
        $hasPublicLibraryModule = $modules->contains(fn (ELearningModule $m) => (bool) $m->is_public_library);
        $showModuleDivisionFilter = $moduleDivisions->count() > 1
            || ($moduleDivisions->count() === 1 && ($hasUnassignedDivisionModule || $hasPublicLibraryModule));

        return view('e-learning.assignments.create', [
            'modules' => $modules,
            'moduleDivisions' => $moduleDivisions,
            'hasUnassignedDivisionModule' => $hasUnassignedDivisionModule,
            'showModuleDivisionFilter' => $showModuleDivisionFilter,
            'subordinates' => $subordinates,
            'subordinateMetadata' => $subordinateMetadata,
            'branches' => $branches,
            'divisions' => $divisions,
            'showDivisionFilter' => $showDivisionFilter,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($this->permissions->canAccessAssignmentWorkspace($user), 403);

        $validated = $request->validate([
            'module_id' => ['required', 'integer', 'exists:e_learning_modules,id'],
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['nullable', 'integer', 'exists:branches,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        $module = ELearningModule::findOrFail($validated['module_id']);
        $preFlight = $this->youtubeVerifier->preFlightCheckModules([$module], 4);
        if (! empty($preFlight['blocked'])) {
            return back()->withInput()->withErrors([
                'module_id' => "Penugasan dibatalkan: Video YouTube pada modul \"{$module->title}\" tidak dapat diputar (Pribadi / dihapus / embed dimatikan). Periksa modul terlebih dahulu.",
            ]);
        }

        $created = $this->assignmentService->assignStandaloneModule(
            $user,
            $module,
            $validated['user_ids'],
            $validated['branch_ids'] ?? [],
            $validated['due_date'] ?? null
        );

        $count = count($created);

        $redirect = redirect()
            ->route('e-learning-karyawan.assignments.index')
            ->with('success', "Berhasil menugaskan modul \"{$module->title}\" kepada {$count} peserta.");

        if (! empty($preFlight['timeouts'])) {
            $redirect->with('warning', "Peringatan: Koneksi ke YouTube lambat saat memverifikasi \"{$module->title}\", namun penugasan tetap dibuat.");
        }

        return $redirect;
    }

    public function excuse(Request $request, ELearningAssignment $assignment)
    {
        $user = $request->user();
        $assignment->loadMissing(['assignable', 'parent.assignable']);
        abort_unless($this->permissions->canExcuseAssignment($user, $assignment), 403);

        $validated = $request->validate([
            'excused_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'excused_reason.required' => 'Alasan pengecualian wajib diisi.',
            'excused_reason.min' => 'Alasan pengecualian minimal 5 karakter.',
            'excused_reason.max' => 'Alasan pengecualian maksimal 500 karakter.',
        ]);

        DB::transaction(function () use ($assignment, $user, $validated): void {
            /** @var ELearningAssignment $locked */
            $locked = ELearningAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'passed') {
                abort(422, 'Penugasan yang sudah lulus tidak dapat dikecualikan.');
            }

            $locked->update([
                'status' => 'excused',
                'excused_reason' => trim((string) $validated['excused_reason']),
                'excused_by_user_id' => $user->id,
                'excused_by_name_snapshot' => $user->name,
                'excused_at' => now(),
            ]);

            if ($locked->parent_assignment_id) {
                app(LearningPlayerService::class)->propagateParentCourseCompletion($locked);
            }
        });

        return back()->with('success', 'Penugasan ditandai sebagai Dikecualikan — Kendala Materi.');
    }

    public function destroy(Request $request, ELearningAssignment $assignment)
    {
        $this->assignmentService->cancelAssignment($request->user(), $assignment);

        return redirect()
            ->route('e-learning-karyawan.assignments.index')
            ->with('success', 'Penugasan berhasil dibatalkan dan dihapus.');
    }
}
