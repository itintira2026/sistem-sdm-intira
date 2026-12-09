<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class MonitoringReportService
{
    public function __construct(private readonly ELearningPermissionService $permissions) {}

    /** @param array<string, mixed> $filters */
    public function assignmentsQuery(User $viewer, array $filters = []): Builder
    {
        abort_unless($this->permissions->canViewMonitoring($viewer), 403);

        $visibleUserIds = $this->permissions->monitoringScope($viewer)->select('users.id');
        $query = ELearningAssignment::query()
            ->where(function (Builder $scope) use ($viewer, $visibleUserIds): void {
                $scope->whereIn('user_id', $visibleUserIds);
                if ($this->permissions->hasGlobalMonitoringAccess($viewer)) {
                    $scope->orWhere(function (Builder $snapshots) use ($viewer): void {
                        $snapshots->whereNull('user_id');
                        if (! $this->permissions->canMonitorAllRoles($viewer)) {
                            $snapshots->whereIn('participant_role_snapshot', $this->permissions->monitoringRoleOptions($viewer));
                        }
                    });
                    return;
                }

                $branchIds = $this->visibleBranchIds($viewer);
            $allowedRoles = $this->permissions->monitoringRoleOptions($viewer);
                if ($branchIds->isNotEmpty()) {
                    $scope->orWhere(function (Builder $snapshots) use ($branchIds, $allowedRoles): void {
                        $snapshots->whereNull('user_id')
                            ->whereIn('assigned_branch_id', $branchIds)
                            ->whereIn('participant_role_snapshot', $allowedRoles);
                    });
                }
            })
            ->with([
                'user.roles',
                'assignable' => fn (\Illuminate\Database\Eloquent\Relations\MorphTo $morphTo) => $morphTo->morphWith([
                    ELearningModule::class => [
                        'assessments' => fn ($q) => $q->where('type', 'post_test')->where('is_active', true),
                    ],
                ]),
                'parent.assignable',
                'assignedBranch',
            ]);

        return $this->applyFilters($query, $viewer, $filters);
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, User $viewer, array $filters): Builder
    {
        if (! empty($filters['korwil_id']) && $this->permissions->hasGlobalMonitoringAccess($viewer)) {
            $korwil = User::query()->whereKey($filters['korwil_id'])->where('is_active', true)->role('korwil')->first();
            $branchIds = $korwil?->branches()->where('branches.is_active', true)->pluck('branches.id') ?? collect();
            if ($branchIds->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('assigned_branch_id', $branchIds);
            }
        }

        if (! empty($filters['division_id'])) {
            $divisionId = (int) $filters['division_id'];
            $query->where(function (Builder $divisionQuery) use ($divisionId): void {
                $divisionQuery->whereHasMorph('assignable', [ELearningModule::class], fn (Builder $module) => $module->where('division_id', $divisionId))
                    ->orWhereHasMorph('assignable', [ELearningCourse::class], function (Builder $course) use ($divisionId): void {
                        $course->whereHas('courseDivisions', fn (Builder $division) => $division->where('division_id', $divisionId))
                            ->orWhereHas('items', fn (Builder $item) => $item->where('division_id', $divisionId));
                    });
            });
        }

        if (! empty($filters['branch_id'])) {
            $query->where('assigned_branch_id', (int) $filters['branch_id']);
        }

        if (! empty($filters['role'])) {
            $query->where('participant_role_snapshot', $filters['role']);
        }

        if (($filters['scope'] ?? '') === 'active') {
            $query->whereIn('status', ['assigned', 'pre_test_pending', 'in_progress', 'post_test_pending', 'waiting_essay_review', 'remedial']);
        } elseif (($filters['scope'] ?? '') === 'history') {
            $query->where(function (Builder $history): void {
                $history->whereIn('status', ['passed', 'failed'])
                    ->orWhere(fn (Builder $overdue) => $overdue->where('status', '!=', 'passed')->overdue());
            });
        }

        if (($filters['status'] ?? '') === 'overdue') {
            $query->overdue();
        } elseif (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['search'])) {
            $needle = '%'.addcslashes(trim((string) $filters['search']), '%_\\').'%';
            $query->where(function (Builder $search) use ($needle): void {
                $search->where('participant_name_snapshot', 'like', $needle)
                    ->orWhere('participant_branch_snapshot', 'like', $needle)
                    ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $needle))
                    ->orWhereHasMorph('assignable', [ELearningModule::class, ELearningCourse::class], fn (Builder $assignable) => $assignable->where('title', 'like', $needle));
            });
        }

        return $query;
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
