<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

class MonitoringReportService
{
    public function __construct(private readonly ELearningPermissionService $permissions) {}

    /** @param array<string, mixed> $filters */
    public function baseAssignmentsQuery(User $viewer, array $filters = []): Builder
    {
        abort_unless($this->permissions->canViewMonitoring($viewer), 403);

        $visibleUserIds = $this->permissions->monitoringScope($viewer)->select('users.id');
        $query = ELearningAssignment::query()
            ->where(function (Builder $scope) use ($viewer, $visibleUserIds): void {
                $scope->whereIn('e_learning_assignments.user_id', $visibleUserIds);
                if ($this->permissions->hasGlobalMonitoringAccess($viewer)) {
                    $scope->orWhere(function (Builder $snapshots) use ($viewer): void {
                        $snapshots->whereNull('e_learning_assignments.user_id');
                        if (! $this->permissions->canMonitorAllRoles($viewer)) {
                            $snapshots->whereIn('e_learning_assignments.participant_role_snapshot', $this->permissions->monitoringRoleOptions($viewer));
                        }
                    });

                    return;
                }

                $branchIds = $this->visibleBranchIds($viewer);
                $allowedRoles = $this->permissions->monitoringRoleOptions($viewer);
                if ($branchIds->isNotEmpty()) {
                    $scope->orWhere(function (Builder $snapshots) use ($branchIds, $allowedRoles): void {
                        $snapshots->whereNull('e_learning_assignments.user_id')
                            ->whereIn('e_learning_assignments.assigned_branch_id', $branchIds)
                            ->whereIn('e_learning_assignments.participant_role_snapshot', $allowedRoles);
                    });
                }
            });

        return $this->applyFilters($query, $viewer, $filters);
    }

    /** @param array<string, mixed> $filters */
    public function assignmentsQuery(User $viewer, array $filters = [], ?string $sort = null): Builder
    {
        $query = $this->baseAssignmentsQuery($viewer, $filters)
            ->with([
                'user.roles',
                'user.branches',
                'assignable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                    ELearningModule::class => [
                        'assessments' => fn ($q) => $q->where('type', 'post_test')->where('is_active', true),
                    ],
                ]),
                'parent.assignable',
                'assignedBranch',
            ]);

        if ($sort !== null) {
            $this->applyAssignmentSorting($query, $sort);
        }

        return $query;
    }

    /** @param array<string, mixed> $filters */
    public function employeesQuery(User $viewer, array $filters = [], string $sort = 'priority'): Builder
    {
        abort_unless($this->permissions->canViewMonitoring($viewer), 403);

        $query = $this->permissions->monitoringScope($viewer)
            ->select('users.*')
            ->whereHas('eLearningAssignments', fn (Builder $q) => $this->applyFilters($q, $viewer, $filters))
            ->withCount([
                'eLearningAssignments as total_assignments_count' => fn (Builder $q) => $this->applyFilters($q, $viewer, $filters),
                'eLearningAssignments as passed_assignments_count' => fn (Builder $q) => $this->applyFilters($q, $viewer, $filters)
                    ->where('e_learning_assignments.status', 'passed'),
                'eLearningAssignments as in_progress_assignments_count' => fn (Builder $q) => $this->applyFilters($q, $viewer, $filters)
                    ->whereIn('e_learning_assignments.status', ['assigned', 'pre_test_pending', 'in_progress', 'post_test_pending', 'remedial']),
                'eLearningAssignments as overdue_assignments_count' => fn (Builder $q) => $this->applyFilters($q, $viewer, $filters)
                    ->whereNotIn('e_learning_assignments.status', ['passed', 'excused'])
                    ->overdue(),
                'eLearningAssignments as failed_assignments_count' => fn (Builder $q) => $this->applyFilters($q, $viewer, $filters)
                    ->where('e_learning_assignments.status', 'failed'),
                'eLearningAssignments as waiting_review_assignments_count' => fn (Builder $q) => $this->applyFilters($q, $viewer, $filters)
                    ->where('e_learning_assignments.status', 'waiting_essay_review'),
                'eLearningAssignments as priority_issues_count' => fn (Builder $q) => $this->applyFilters($q, $viewer, $filters)
                    ->where(function (Builder $p): void {
                        $p->where('e_learning_assignments.status', 'failed')
                            ->orWhere(fn (Builder $o) => $o->whereNotIn('e_learning_assignments.status', ['passed', 'excused'])->overdue());
                    }),
            ])
            ->withAvg([
                'eLearningAssignments as assignments_avg_final_score' => fn (Builder $q) => $this->applyFilters($q, $viewer, $filters)
                    ->where('e_learning_assignments.status', '!=', 'excused')
                    ->whereNotNull('e_learning_assignments.final_score'),
            ], 'final_score')
            ->addSelect([
                'latest_activity_at' => $this->applyFilters(
                    ELearningAssignment::query()
                        ->selectRaw('MAX(COALESCE(e_learning_assignments.completed_at, e_learning_assignments.updated_at, e_learning_assignments.assigned_at))')
                        ->whereColumn('e_learning_assignments.user_id', 'users.id'),
                    $viewer,
                    $filters
                ),
            ])
            ->with([
                'branches',
                'roles',
                'division',
                'eLearningAssignments' => function ($relation) use ($viewer, $filters): void {
                    $builder = $relation instanceof Relation ? $relation->getQuery() : $relation;
                    $this->applyFilters($builder, $viewer, $filters);
                    $this->applyAssignmentSorting($builder, 'priority');
                    $relation->with([
                        'assignable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                            ELearningModule::class => [
                                'assessments' => fn ($q) => $q->where('type', 'post_test')->where('is_active', true),
                            ],
                        ]),
                        'parent.assignable',
                        'assignedBranch',
                    ]);
                },
            ]);

        if ($sort === 'name_asc') {
            $query->orderBy('users.name', 'asc')->orderBy('users.id', 'asc');
        } elseif ($sort === 'latest_activity') {
            $query->orderByDesc('latest_activity_at')->orderBy('users.name', 'asc')->orderBy('users.id', 'asc');
        } else {
            $query->orderByDesc('priority_issues_count')
                ->orderByDesc('failed_assignments_count')
                ->orderByDesc('overdue_assignments_count')
                ->orderByDesc('waiting_review_assignments_count')
                ->orderBy('users.name', 'asc')
                ->orderBy('users.id', 'asc');
        }

        return $query;
    }

    /** @param array<string, mixed> $filters */
    public function orphanSnapshotAssignmentsQuery(User $viewer, array $filters = []): Builder
    {
        $query = $this->baseAssignmentsQuery($viewer, $filters)
            ->whereNull('e_learning_assignments.user_id')
            ->with([
                'assignable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                    ELearningModule::class => [
                        'assessments' => fn ($q) => $q->where('type', 'post_test')->where('is_active', true),
                    ],
                ]),
                'parent.assignable',
                'assignedBranch',
            ]);

        return $this->applyAssignmentSorting($query, 'priority');
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{total: int, passed: int, waitingReview: int, inProgress: int, overdue: int, failed: int, needsAction: int, averageScore: float|null, passRate: float|null}
     */
    public function summaryMetrics(User $viewer, array $filters = []): array
    {
        $nowInAppTz = now()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');

        $agg = $this->baseAssignmentsQuery($viewer, $filters)
            ->selectRaw(
                "COUNT(*) as total_count,
                SUM(CASE WHEN e_learning_assignments.status = 'passed' THEN 1 ELSE 0 END) as passed_count,
                SUM(CASE WHEN e_learning_assignments.status = 'waiting_essay_review' THEN 1 ELSE 0 END) as waiting_review_count,
                SUM(CASE WHEN e_learning_assignments.status IN ('assigned', 'pre_test_pending', 'in_progress', 'post_test_pending', 'remedial') THEN 1 ELSE 0 END) as in_progress_count,
                SUM(CASE WHEN e_learning_assignments.status NOT IN ('passed', 'excused') AND e_learning_assignments.due_date IS NOT NULL AND e_learning_assignments.due_date < ? THEN 1 ELSE 0 END) as overdue_count,
                SUM(CASE WHEN e_learning_assignments.status = 'failed' THEN 1 ELSE 0 END) as failed_count,
                SUM(CASE WHEN e_learning_assignments.status = 'failed' OR (e_learning_assignments.status NOT IN ('passed', 'excused') AND e_learning_assignments.due_date IS NOT NULL AND e_learning_assignments.due_date < ?) THEN 1 ELSE 0 END) as needs_action_count,
                AVG(CASE WHEN e_learning_assignments.status != 'excused' THEN e_learning_assignments.final_score ELSE NULL END) as avg_score",
                [$nowInAppTz, $nowInAppTz]
            )
            ->toBase()
            ->first();

        $total = (int) ($agg->total_count ?? 0);
        $passed = (int) ($agg->passed_count ?? 0);
        $waitingReview = (int) ($agg->waiting_review_count ?? 0);
        $inProgress = (int) ($agg->in_progress_count ?? 0);
        $overdue = (int) ($agg->overdue_count ?? 0);
        $failed = (int) ($agg->failed_count ?? 0);
        $needsAction = (int) ($agg->needs_action_count ?? 0);
        $averageScore = $agg && $agg->avg_score !== null ? (float) $agg->avg_score : null;
        $passRate = $total > 0 ? round(($passed / $total) * 100, 1) : null;

        return compact(
            'total',
            'passed',
            'waitingReview',
            'inProgress',
            'overdue',
            'failed',
            'needsAction',
            'averageScore',
            'passRate'
        );
    }

    public function applyAssignmentSorting(Builder $query, string $sort = 'priority'): Builder
    {
        if ($sort === 'name_asc') {
            return $query
                ->orderBy('e_learning_assignments.participant_name_snapshot', 'asc')
                ->orderByDesc('e_learning_assignments.assigned_at')
                ->orderByDesc('e_learning_assignments.id');
        }

        if ($sort === 'latest_activity') {
            return $query
                ->orderByRaw('COALESCE(e_learning_assignments.completed_at, e_learning_assignments.updated_at, e_learning_assignments.assigned_at) DESC')
                ->orderByDesc('e_learning_assignments.id');
        }

        $nowInAppTz = now()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');

        return $query
            ->orderByRaw(
                "CASE
                    WHEN e_learning_assignments.status = 'failed' THEN 1
                    WHEN e_learning_assignments.status = 'waiting_essay_review' THEN 2
                    WHEN e_learning_assignments.status NOT IN ('passed', 'excused') AND e_learning_assignments.due_date IS NOT NULL AND e_learning_assignments.due_date < ? THEN 3
                    WHEN e_learning_assignments.status NOT IN ('passed', 'excused') THEN 4
                    ELSE 5
                END ASC",
                [$nowInAppTz]
            )
            ->orderByDesc('e_learning_assignments.assigned_at')
            ->orderByDesc('e_learning_assignments.id');
    }

    /** @param array<string, mixed> $filters */
    public function applyFilters(Builder|Relation $query, User $viewer, array $filters): Builder
    {
        $builder = $query instanceof Relation ? $query->getQuery() : $query;

        if (! empty($filters['korwil_id']) && $this->permissions->hasGlobalMonitoringAccess($viewer)) {
            $korwil = User::query()->whereKey($filters['korwil_id'])->where('is_active', true)->role('korwil')->first();
            $branchIds = $korwil?->branches()->where('branches.is_active', true)->pluck('branches.id') ?? collect();
            if ($branchIds->isEmpty()) {
                $builder->whereRaw('1 = 0');
            } else {
                $builder->whereIn('e_learning_assignments.assigned_branch_id', $branchIds);
            }
        }

        if (! empty($filters['division_id'])) {
            $divisionId = (int) $filters['division_id'];
            $builder->where(function (Builder $divisionQuery) use ($divisionId): void {
                $divisionQuery->whereHasMorph('assignable', [ELearningModule::class], fn (Builder $module) => $module->where('division_id', $divisionId))
                    ->orWhereHasMorph('assignable', [ELearningCourse::class], function (Builder $course) use ($divisionId): void {
                        $course->whereHas('courseDivisions', fn (Builder $division) => $division->where('division_id', $divisionId))
                            ->orWhereHas('items', fn (Builder $item) => $item->where('division_id', $divisionId));
                    });
            });
        }

        if (! empty($filters['branch_id'])) {
            $builder->where('e_learning_assignments.assigned_branch_id', (int) $filters['branch_id']);
        }

        if (! empty($filters['role'])) {
            $builder->where('e_learning_assignments.participant_role_snapshot', $filters['role']);
        }

        if (($filters['scope'] ?? '') === 'active') {
            $builder->whereIn('e_learning_assignments.status', ['assigned', 'pre_test_pending', 'in_progress', 'post_test_pending', 'waiting_essay_review', 'remedial']);
        } elseif (($filters['scope'] ?? '') === 'history') {
            $builder->where(function (Builder $history): void {
                $history->whereIn('e_learning_assignments.status', ['passed', 'failed'])
                    ->orWhere(fn (Builder $overdue) => $overdue->where('e_learning_assignments.status', '!=', 'passed')->overdue());
            });
        }

        if (($filters['status'] ?? '') === 'overdue') {
            $builder->overdue();
        } elseif (! empty($filters['status'])) {
            $builder->where('e_learning_assignments.status', $filters['status']);
        }

        if (! empty($filters['periode']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $filters['periode']) === 1) {
            $start = Carbon::createFromFormat('Y-m', (string) $filters['periode'], config('app.timezone'))->startOfMonth()->format('Y-m-d H:i:s');
            $end = Carbon::createFromFormat('Y-m', (string) $filters['periode'], config('app.timezone'))->endOfMonth()->format('Y-m-d H:i:s');
            $builder->where(function (Builder $periodeQuery) use ($start, $end): void {
                $periodeQuery->whereBetween('e_learning_assignments.assigned_at', [$start, $end])
                    ->orWhereBetween('e_learning_assignments.completed_at', [$start, $end]);
            });
        }

        if (! empty($filters['search'])) {
            $needle = '%'.addcslashes(trim((string) $filters['search']), '%_\\').'%';
            $builder->where(function (Builder $search) use ($needle): void {
                $search->where('e_learning_assignments.participant_name_snapshot', 'like', $needle)
                    ->orWhere('e_learning_assignments.participant_branch_snapshot', 'like', $needle)
                    ->orWhereIn('e_learning_assignments.user_id', User::query()->select('users.id')->where('users.name', 'like', $needle))
                    ->orWhereHasMorph('assignable', [ELearningModule::class, ELearningCourse::class], fn (Builder $assignable) => $assignable->where('title', 'like', $needle));
            });
        }

        return $builder;
    }

    private function visibleBranchIds(User $viewer)
    {
        if ($viewer->hasRole('korwil')) {
            return $viewer->branches()->where('branches.is_active', true)->pluck('branches.id');
        }

        if ($this->permissions->isAreaManagerOnly($viewer)) {
            $ids = $viewer->managedBranches()->where('branches.is_active', true)->pluck('branches.id');

            return $ids->isEmpty()
                ? $viewer->branches()->where('branches.is_active', true)->pluck('branches.id')
                : $ids;
        }

        return collect();
    }
}
