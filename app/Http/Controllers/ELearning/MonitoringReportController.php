<?php

namespace App\Http\Controllers\ELearning;

use App\Exports\ELearning\MonitoringReportExcelExport;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use App\Services\ELearning\ELearningCsvExportService;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\MonitoringReportService;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class MonitoringReportController extends Controller
{
    private const STATUSES = [
        'assigned', 'pre_test_pending', 'in_progress', 'post_test_pending',
        'waiting_essay_review', 'remedial', 'passed', 'failed', 'overdue',
    ];

    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly MonitoringReportService $reports,
        private readonly \App\Services\ELearning\TimezoneResolverService $timezoneResolver,
        private readonly ELearningCsvExportService $csvExports,
    ) {}

    public function index(Request $request)
    {
        $viewer = $request->user();
        abort_unless($this->permissions->canViewMonitoring($viewer), 403);
        $viewer->loadMissing(['roles', 'division']);

        $filters = $request->validate([
            'view_mode' => ['nullable', 'in:employee,assignment'],
            'sort' => ['nullable', 'in:priority,name_asc,latest_activity'],
            'korwil_id' => ['nullable', 'integer'],
            'division_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'role' => ['nullable', Rule::in($this->permissions->monitoringRoleOptions($viewer))],
            'status' => ['nullable', 'in:'.implode(',', self::STATUSES)],
            'scope' => ['nullable', 'in:active,history'],
            'periode' => ['nullable', 'regex:'.ELearningCsvExportService::PERIODE_REGEX],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $viewMode = $filters['view_mode'] ?? 'employee';
        $sort = $filters['sort'] ?? 'priority';
        $summary = $this->reports->summaryMetrics($viewer, $filters);

        $employees = null;
        $assignments = null;
        $orphanSnapshots = collect();

        if ($viewMode === 'assignment') {
            $assignments = $this->reports->assignmentsQuery($viewer, $filters, $sort)
                ->paginate(20)
                ->withQueryString();
        } else {
            $employees = $this->reports->employeesQuery($viewer, $filters, $sort)
                ->paginate(20)
                ->withQueryString();

            foreach ($employees->getCollection() as $employee) {
                foreach ($employee->eLearningAssignments as $assignment) {
                    $assignment->setRelation('user', $employee);
                }
            }

            if ($employees->currentPage() === 1) {
                $orphanSnapshots = $this->reports->orphanSnapshotAssignmentsQuery($viewer, $filters)
                    ->limit(50)
                    ->get();
            }
        }

        $branchQuery = Branch::query()->where('is_active', true)->orderBy('name');
        if (! $this->permissions->hasGlobalMonitoringAccess($viewer)) {
            $branchIds = $viewer->branches()->where('branches.is_active', true)->pluck('branches.id');
            $branchQuery->whereIn('id', $branchIds);
        }
        $branches = $branchQuery->get();
        $divisions = Division::query()->orderBy('name')->get();
        $korwils = $this->permissions->hasGlobalMonitoringAccess($viewer)
            ? User::query()->where('is_active', true)->role('korwil')->orderBy('name')->get()
            : collect();

        return view('e-learning.monitoring.index', [
            'viewMode' => $viewMode,
            'sort' => $sort,
            'employees' => $employees,
            'assignments' => $assignments,
            'orphanSnapshots' => $orphanSnapshots,
            'filters' => $filters,
            'branches' => $branches,
            'divisions' => $divisions,
            'korwils' => $korwils,
            'roleOptions' => $this->permissions->monitoringRoleOptions($viewer),
            'isGlobalMonitor' => $this->permissions->hasGlobalMonitoringAccess($viewer),
            'permissions' => $this->permissions,
            'timezoneResolver' => $this->timezoneResolver,
            'summary' => $summary,
        ]);
    }

    public function export(Request $request)
    {
        $viewer = $request->user();
        abort_unless($this->permissions->canViewMonitoring($viewer), 403);
        $filters = $request->validate([
            'view_mode' => ['nullable', 'in:employee,assignment'],
            'sort' => ['nullable', 'in:priority,name_asc,latest_activity'],
            'korwil_id' => ['nullable', 'integer'],
            'division_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'role' => ['nullable', Rule::in($this->permissions->monitoringRoleOptions($viewer))],
            'status' => ['nullable', 'in:'.implode(',', self::STATUSES)],
            'scope' => ['nullable', 'in:active,history'],
            'periode' => ['nullable', 'regex:'.ELearningCsvExportService::PERIODE_REGEX],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $rows = $this->reports->assignmentsQuery($viewer, $filters)
            ->orderByDesc('assigned_at')->orderByDesc('id')->get();

        return Excel::download(
            new MonitoringReportExcelExport($rows),
            'monitoring-e-learning.xlsx'
        );
    }

    public function exportCsv(Request $request)
    {
        $viewer = $request->user();
        abort_unless($this->permissions->canViewMonitoring($viewer), 403);

        $filters = $request->validate([
            'mode' => ['nullable', 'in:summary,detailed'],
            'sort' => ['nullable', 'in:priority,name_asc,latest_activity'],
            'korwil_id' => ['nullable', 'integer'],
            'division_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'role' => ['nullable', Rule::in($this->permissions->monitoringRoleOptions($viewer))],
            'status' => ['nullable', 'in:'.implode(',', self::STATUSES)],
            'scope' => ['nullable', 'in:active,history'],
            'periode' => ['nullable', 'regex:'.ELearningCsvExportService::PERIODE_REGEX],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $mode = $filters['mode'] ?? 'summary';
        $sort = $filters['sort'] ?? 'priority';

        return $mode === 'detailed'
            ? $this->csvExports->exportMonitoringDetailed($viewer, $filters, $sort)
            : $this->csvExports->exportMonitoringSummary($viewer, $filters, $sort);
    }

    public function exportEmployeeCsv(Request $request, User $employee)
    {
        $viewer = $request->user();
        abort_unless($this->permissions->canViewEmployeeProfile($viewer, $employee), 403);

        $validated = $request->validate([
            'periode' => ['nullable', 'regex:'.ELearningCsvExportService::PERIODE_REGEX],
        ]);

        return $this->csvExports->exportEmployeeProfile($employee, $validated['periode'] ?? null);
    }

    public function profile(Request $request, User $employee)
    {
        $viewer = $request->user();
        abort_unless($this->permissions->canViewEmployeeProfile($viewer, $employee), 403);

        $assignments = ELearningAssignment::query()
            ->where('user_id', $employee->id)
            ->with([
                'assignable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                    ELearningModule::class => [
                        'assessments' => fn ($q) => $q->where('type', 'post_test')->where('is_active', true),
                        'division',
                        'ownerDivision',
                    ],
                    ELearningCourse::class => [
                        'items.division',
                        'courseDivisions.division',
                    ],
                ]),
                'parent.assignable',
                'assignedBy',
                'assignedBranch',
                'attempts' => fn ($q) => $q->reorder()
                    ->orderByDesc('attempt_number')
                    ->orderByDesc('submitted_at')
                    ->orderByDesc('id')
                    ->with('assessment'),
                'lastResetBy',
                'watchLogs',
            ])
            ->orderByRaw('COALESCE(completed_at, updated_at, assigned_at) DESC')
            ->orderByDesc('id')
            ->get();

        $assignmentsById = $assignments->keyBy('id');
        $courseAssignments = $assignments
            ->filter(fn (ELearningAssignment $a) => $a->parent_assignment_id === null && $a->assignable_type === ELearningCourse::class)
            ->values();
        $rootCourseIds = $courseAssignments->pluck('id')->all();
        $childrenByParent = $assignments
            ->filter(fn (ELearningAssignment $a) => $a->parent_assignment_id !== null)
            ->groupBy('parent_assignment_id');
        $standaloneAssignments = $assignments
            ->filter(fn (ELearningAssignment $a) => ($a->parent_assignment_id === null && $a->assignable_type !== ELearningCourse::class)
                || ($a->parent_assignment_id !== null && ! in_array($a->parent_assignment_id, $rootCourseIds, true)))
            ->values();

        $divisionOptions = [];
        $assignmentFilterMeta = [];

        foreach ($assignments as $assignment) {
            $needsAction = in_array($assignment->status, ['failed', 'remedial', 'waiting_essay_review'], true) || $assignment->is_overdue;
            $isPassed = $assignment->status === 'passed';

            if ($assignment->assignable_type === ELearningCourse::class) {
                /** @var ELearningCourse|null $course */
                $course = $assignment->assignable;
                $courseDivisionIds = [];

                if ($course) {
                    foreach ($course->courseDivisions as $cd) {
                        if ($cd->division) {
                            $divisionOptions[$cd->division->id] = $cd->division->name;
                            $courseDivisionIds[$cd->division->id] = $cd->division->id;
                        }
                    }
                    foreach ($course->items as $item) {
                        if ($item->division) {
                            $divisionOptions[$item->division->id] = $item->division->name;
                            $courseDivisionIds[$item->division->id] = $item->division->id;
                        }
                    }
                }

                foreach ($childrenByParent->get($assignment->id, collect()) as $child) {
                    $childMod = $child->assignable instanceof ELearningModule ? $child->assignable : null;
                    $childDiv = $childMod?->ownerDivision ?? $childMod?->division;
                    if ($childDiv) {
                        $divisionOptions[$childDiv->id] = $childDiv->name;
                        $courseDivisionIds[$childDiv->id] = $childDiv->id;
                    }
                }

                $assignmentFilterMeta[$assignment->id] = [
                    'type' => 'course',
                    'is_passed' => $isPassed,
                    'needs_action' => $needsAction,
                    'division_ids' => array_values($courseDivisionIds),
                    'division_name' => null,
                ];

                continue;
            }

            /** @var ELearningModule|null $module */
            $module = $assignment->assignable instanceof ELearningModule ? $assignment->assignable : null;
            $parentCourse = $assignment->parent_assignment_id
                ? ($assignmentsById->get($assignment->parent_assignment_id)?->assignable instanceof ELearningCourse
                    ? $assignmentsById->get($assignment->parent_assignment_id)->assignable
                    : null)
                : null;
            $courseItemDivision = $parentCourse
                ? $parentCourse->items->firstWhere('module_id', $assignment->assignable_id)?->division
                : null;
            $division = $courseItemDivision ?? $module?->ownerDivision ?? $module?->division;

            if ($division) {
                $divisionOptions[$division->id] = $division->name;
            }

            $assignmentFilterMeta[$assignment->id] = [
                'type' => 'module',
                'is_passed' => $isPassed,
                'needs_action' => $needsAction,
                'division_ids' => $division ? [$division->id] : [],
                'division_name' => $division?->name,
            ];
        }

        asort($divisionOptions);

        $totalAssigned = $assignments->count();
        $passed = $assignments->where('status', 'passed')->count();
        $inProgress = $assignments->whereIn('status', ['assigned', 'pre_test_pending', 'in_progress', 'post_test_pending', 'waiting_essay_review', 'remedial'])->count();
        $overdue = (clone $this->profileAssignmentsQuery($employee))->where('status', '!=', 'passed')->overdue()->count();
        $averagePostTestScore = ELearningAttempt::query()
            ->whereHas('assignment', fn ($query) => $query->where('user_id', $employee->id))
            ->whereHas('assessment', fn ($query) => $query->where('type', 'post_test'))
            ->whereNotNull('total_score')->avg('total_score');
        $canReset = fn (ELearningAssignment $assignment): bool => $this->permissions->canResetAttempt($viewer, $assignment);

        return view('e-learning.monitoring.profile', [
            'employee' => $employee->loadMissing(['roles', 'division', 'branches']),
            'assignments' => $assignments,
            'courseAssignments' => $courseAssignments,
            'childrenByParent' => $childrenByParent,
            'standaloneAssignments' => $standaloneAssignments,
            'assignmentFilterMeta' => $assignmentFilterMeta,
            'divisionOptions' => $divisionOptions,
            'canReset' => $canReset,
            'timezoneResolver' => $this->timezoneResolver,
            'summary' => compact('totalAssigned', 'passed', 'inProgress', 'overdue', 'averagePostTestScore'),
        ]);
    }

    private function profileAssignmentsQuery(User $employee)
    {
        return ELearningAssignment::query()->where('user_id', $employee->id);
    }

    public function inspectAttempt(Request $request, ELearningAttempt $attempt)
    {
        $viewer = $request->user();
        $attempt->load([
            'assignment.user.roles',
            'assignment.user.branches',
            'assignment.assignable',
            'assignment.parent.assignable',
            'assignment.assignedBranch',
            'assignment.watchLogs',
            'assessment.module',
            'answers.question.options',
            'answers.selectedOption',
            'gradedBy',
        ]);

        $assignment = $attempt->assignment;
        abort_unless($assignment !== null && $this->permissions->canViewLearnerProfile($viewer, $assignment), 403);

        $answers = $attempt->answers
            ->sortBy(fn (ELearningAttemptAnswer $answer): string => sprintf(
                '%06d-%010d',
                (int) ($answer->question?->sort_order ?? 999999),
                (int) $answer->id
            ))
            ->values();

        $watchLogs = $assignment->watchLogs;
        $totalWatchedSeconds = (int) $watchLogs->sum('duration_seconds');
        $completedWatchSessions = $watchLogs->filter(
            fn ($log): bool => (bool) $log->is_completed_session && $log->ended_at !== null
        )->count();

        $assessmentDurationSeconds = ($attempt->started_at && $attempt->submitted_at)
            ? max(0, (int) $attempt->started_at->diffInSeconds($attempt->submitted_at))
            : null;

        return view('e-learning.monitoring.attempt', [
            'attempt' => $attempt,
            'assignment' => $assignment,
            'answers' => $answers,
            'watchSummary' => [
                'total_seconds' => $totalWatchedSeconds,
                'completed_sessions' => $completedWatchSessions,
                'total_sessions' => $watchLogs->count(),
                'replay_count' => $assignment->replay_count,
            ],
            'assessmentDurationSeconds' => $assessmentDurationSeconds,
            'timezoneResolver' => $this->timezoneResolver,
            'permissions' => $this->permissions,
        ]);
    }

    public function downloadAnswerFile(Request $request, ELearningAttemptAnswer $answer)
    {
        $viewer = $request->user();
        $answer->load(['attempt.assignment.user', 'attempt.assignment.assignedBranch']);
        $assignment = $answer->attempt?->assignment;

        abort_unless($assignment !== null && $this->permissions->canViewLearnerProfile($viewer, $assignment), 403);
        abort_unless($answer->file_path && Storage::disk('local')->exists($answer->file_path), 404);

        return Storage::disk('local')->download($answer->file_path, basename($answer->file_path));
    }

}
