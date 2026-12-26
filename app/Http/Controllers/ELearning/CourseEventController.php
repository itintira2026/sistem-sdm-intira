<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\ELearning\ELearningCourse;
use App\Services\ELearning\CourseEventService;
use App\Services\ELearning\ELearningCsvExportService;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\YoutubeVerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourseEventController extends Controller
{
    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly CourseEventService $courseService,
        private readonly \App\Services\ELearning\TimezoneResolverService $timezoneResolver,
        private readonly ELearningCsvExportService $csvExports,
        private readonly YoutubeVerificationService $youtubeVerifier,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($this->permissions->canAccessModuleBank($user), 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'archived'])],
            'target_role' => ['nullable', Rule::in($this->permissions->assignmentTargetRoles($user))],
        ]);
        $courses = $this->courseService->visibleCoursesQuery($user, $filters)
            ->paginate(12)
            ->withQueryString();

        return view('e-learning.courses.index', [
            'courses' => $courses,
            'filters' => $filters,
            'canManageEvents' => $this->permissions->canManageCourses($user),
            'targetRoles' => $this->permissions->assignmentTargetRoles($user),
            'courseService' => $this->courseService,
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($this->permissions->canManageCourses($request->user()), 403);

        return view('e-learning.courses.form', [
            'course' => null,
            'divisions' => Division::query()->orderBy('name')->get(),
            'targetRoles' => ELearningPermissionService::ALL_ROLES,
            'selectedDivisionIds' => [],
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageCourses($user), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'target_role' => ['required', Rule::in(ELearningPermissionService::ALL_ROLES)],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'module_selection_deadline' => ['nullable', 'date'],
            'division_ids' => ['required', 'array', 'min:1'],
            'division_ids.*' => ['integer', 'exists:divisions,id'],
        ]);

        $course = $this->courseService->createCourse($user, $validated);

        return redirect()
            ->route('e-learning-karyawan.courses.show', $course)
            ->with('success', "Event \"{$course->title}\" berhasil dibuat dalam status draft. Kadiv divisi terkait kini dapat memilih modul.");
    }

    public function show(Request $request, ELearningCourse $course)
    {
        $user = $request->user();
        abort_unless($this->permissions->canAccessModuleBank($user), 403);

        if ($user->hasRole('korwil') && ! $this->permissions->isSuperadminOrHr($user) && ! $user->hasRole('kadiv')) {
            abort_unless(in_array($course->target_role, ELearningPermissionService::FIELD_ROLES, true), 403);
        }

        $course->load([
            'creator',
            'courseDivisions.division',
            'courseDivisions.completedBy',
            'items.module',
            'items.division',
        ]);

        $isHrOrAdmin = $this->permissions->isSuperadminOrHr($user);
        $divisionTabs = [];

        foreach ($course->courseDivisions as $cd) {
            $deadlinePassed = $course->module_selection_deadline !== null && now()->greaterThan($course->module_selection_deadline);
            $canEditTab = $course->status === 'draft' && (
                $isHrOrAdmin
                || ($user->hasRole('kadiv') && (int) $user->division_id === (int) $cd->division_id && ! $deadlinePassed)
            );

            $selectedItems = $course->items
                ->where('division_id', $cd->division_id)
                ->keyBy('module_id');

            $divisionTabs[] = [
                'course_division' => $cd,
                'division' => $cd->division,
                'can_edit' => $canEditTab,
                'is_pending_past_deadline' => $this->courseService->isDivisionPendingPastDeadline($course, $cd),
                'selected_items' => $selectedItems,
                'eligible_modules' => $canEditTab
                    ? $this->courseService->eligibleModulesForDivision($user, $cd->division_id)
                    : collect(),
            ];
        }

        $activeDivisionId = (int) $request->query('division_id', 0);
        if ($activeDivisionId === 0) {
            if ($user->hasRole('kadiv') && $user->division_id !== null && $course->courseDivisions->contains('division_id', $user->division_id)) {
                $activeDivisionId = (int) $user->division_id;
            } else {
                $activeDivisionId = (int) ($course->courseDivisions->first()?->division_id ?? 0);
            }
        }

        $participantAssignments = $course->status === 'published'
            ? $course->assignments()
                ->whereNull('parent_assignment_id')
                ->with(['user', 'assignedBranch', 'children'])
                ->orderBy('participant_name_snapshot')
                ->get()
            : collect();

        $lateJoiners = ($course->status === 'published' && $isHrOrAdmin)
            ? $this->courseService->lateJoinerCandidates($course)
            : collect();

        return view('e-learning.courses.show', [
            'course' => $course,
            'divisionTabs' => $divisionTabs,
            'activeDivisionId' => $activeDivisionId,
            'canManageEvents' => $isHrOrAdmin,
            'participantAssignments' => $participantAssignments,
            'lateJoiners' => $lateJoiners,
            'timezoneResolver' => $this->timezoneResolver,
        ]);
    }

    public function edit(Request $request, ELearningCourse $course)
    {
        abort_unless($this->permissions->canManageCourses($request->user()), 403);

        return view('e-learning.courses.form', [
            'course' => $course->load('courseDivisions'),
            'divisions' => Division::query()->orderBy('name')->get(),
            'targetRoles' => ELearningPermissionService::ALL_ROLES,
            'selectedDivisionIds' => $course->courseDivisions->pluck('division_id')->all(),
        ]);
    }

    public function update(Request $request, ELearningCourse $course)
    {
        abort_unless($this->permissions->canManageCourses($request->user()), 403);

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'module_selection_deadline' => ['nullable', 'date'],
        ];

        if ($course->status === 'draft') {
            $rules['target_role'] = ['required', Rule::in(ELearningPermissionService::ALL_ROLES)];
            $rules['division_ids'] = ['required', 'array', 'min:1'];
            $rules['division_ids.*'] = ['integer', 'exists:divisions,id'];
        }

        $validated = $request->validate($rules);
        $updated = $this->courseService->updateCourse($course, $validated);

        return redirect()
            ->route('e-learning-karyawan.courses.show', $updated)
            ->with('success', "Event \"{$updated->title}\" berhasil diperbarui.");
    }

    public function selectModules(Request $request, ELearningCourse $course)
    {
        $user = $request->user();
        abort_unless($this->permissions->canSelectCourseModules($user, $course), 403);

        $validated = $request->validate([
            'division_id' => ['required', 'integer', 'exists:divisions,id'],
            'module_ids' => ['nullable', 'array'],
            'module_ids.*' => ['integer', 'exists:e_learning_modules,id'],
            'is_mandatory' => ['nullable', 'array'],
        ]);

        $this->courseService->syncDivisionModules(
            $user,
            $course,
            (int) $validated['division_id'],
            $validated['module_ids'] ?? [],
            $validated['is_mandatory'] ?? []
        );

        return redirect()
            ->route('e-learning-karyawan.courses.show', ['course' => $course, 'division_id' => $validated['division_id']])
            ->with('success', 'Pilihan modul divisi berhasil disimpan untuk Event ini.');
    }

    public function publish(Request $request, ELearningCourse $course)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageCourses($user), 403);

        $courseModules = $course->items()->with('module')->get()->pluck('module')->filter();
        $preFlight = $this->youtubeVerifier->preFlightCheckModules($courseModules, 4);

        if (! empty($preFlight['blocked'])) {
            $names = collect($preFlight['blocked'])->pluck('title')->implode(', ');

            return back()->withErrors([
                'course' => "Penerbitan Event dibatalkan: Video YouTube pada modul ({$names}) tidak dapat diputar (Pribadi / dihapus / embed dimatikan). Perbaiki akses video sebelum menerbitkan.",
            ]);
        }

        $result = $this->courseService->publishCourse($user, $course);

        $redirect = redirect()
            ->route('e-learning-karyawan.courses.show', $result['course'])
            ->with('success', "Event berhasil diterbitkan dan didistribusikan ke {$result['distributed_users']} peserta aktif.");

        if (! empty($preFlight['timeouts'])) {
            $timeoutNames = collect($preFlight['timeouts'])->pluck('title')->implode(', ');
            $redirect->with('warning', "Peringatan: Koneksi ke YouTube lambat saat memeriksa modul ({$timeoutNames}), namun Event tetap diterbitkan.");
        }

        return $redirect;
    }

    public function enrollLateJoiners(Request $request, ELearningCourse $course)
    {
        $user = $request->user();
        abort_unless($this->permissions->canManageCourses($user), 403);

        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        $enrolled = $this->courseService->enrollLateJoiners(
            $user,
            $course,
            $validated['user_ids'],
            $validated['due_date'] ?? null
        );

        return redirect()
            ->route('e-learning-karyawan.courses.show', $course)
            ->with('success', "Berhasil mendaftarkan {$enrolled} peserta susulan ke Event ini.");
    }

    public function archive(Request $request, ELearningCourse $course)
    {
        abort_unless($this->permissions->canManageCourses($request->user()), 403);

        $this->courseService->archiveCourse($course);

        return redirect()
            ->route('e-learning-karyawan.courses.index')
            ->with('success', "Event \"{$course->title}\" diarsipkan.");
    }

    public function exportCsv(Request $request, ELearningCourse $course)
    {
        $user = $request->user();
        abort_unless($this->permissions->canAccessModuleBank($user), 403);

        if ($user->hasRole('korwil') && ! $this->permissions->isSuperadminOrHr($user) && ! $user->hasRole('kadiv')) {
            abort_unless(in_array($course->target_role, ELearningPermissionService::FIELD_ROLES, true), 403);
        }

        $validated = $request->validate([
            'periode' => ['nullable', 'regex:'.ELearningCsvExportService::PERIODE_REGEX],
        ]);

        return $this->csvExports->exportCourse($user, $course, $validated['periode'] ?? null);
    }
}
