<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use App\Services\ELearning\AssignmentService;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\TimezoneResolverService;
use Illuminate\Http\Request;

class AssignmentController extends Controller
{
    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly AssignmentService $assignmentService,
        private readonly TimezoneResolverService $timezoneResolver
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

        return view('e-learning.assignments.create', [
            'modules' => $modules,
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
        $created = $this->assignmentService->assignStandaloneModule(
            $user,
            $module,
            $validated['user_ids'],
            $validated['branch_ids'] ?? [],
            $validated['due_date'] ?? null
        );

        $count = count($created);

        return redirect()
            ->route('e-learning-karyawan.assignments.index')
            ->with('success', "Berhasil menugaskan modul \"{$module->title}\" kepada {$count} peserta.");
    }

    public function destroy(Request $request, ELearningAssignment $assignment)
    {
        $this->assignmentService->cancelAssignment($request->user(), $assignment);

        return redirect()
            ->route('e-learning-karyawan.assignments.index')
            ->with('success', 'Penugasan berhasil dibatalkan dan dihapus.');
    }
}
