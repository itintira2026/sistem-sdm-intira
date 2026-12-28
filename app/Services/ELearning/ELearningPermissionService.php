<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ELearningPermissionService
{
    public const TOP_LEADERSHIP_ROLES = [
        'direktur_utama',
        'direktur_bisnis',
        'direktur_operasional',
        'ketua',
        'owner',
    ];

    public const FIELD_ROLES = [
        'fo',
        'manager',
        'korwil',
    ];

    public const ALL_ROLES = [
        'fo',
        'manager',
        'finance',
        'hr',
        'marketing',
        'superadmin',
        'owner',
        'ketua',
        'direktur_utama',
        'direktur_bisnis',
        'direktur_operasional',
        'kadiv',
        'staff',
        'korwil',
    ];

    public function isHr(User $user): bool
    {
        if ($user->hasRole('hr')) {
            return true;
        }

        return $user->hasAnyRole(['kadiv', 'staff']) && $user->division?->code === 'hr';
    }

    public function isSuperadminOrHr(User $user): bool
    {
        return $user->hasRole('superadmin') || $this->isHr($user);
    }

    public function primaryRole(User $user): string
    {
        return (string) ($user->getRoleNames()->first() ?? 'staff');
    }

    public function isAreaManagerOnly(User $user): bool
    {
        return $user->hasRole('manager') && ! $user->hasRole('korwil');
    }

    public function canManageModule(User $user, ?ELearningModule $module = null): bool
    {
        if ($this->isSuperadminOrHr($user)) {
            return true;
        }

        if ($user->hasAnyRole(self::TOP_LEADERSHIP_ROLES)) {
            if ($module === null) {
                return true;
            }

            return (int) $module->created_by === (int) $user->id
                || in_array($module->owner_role, self::TOP_LEADERSHIP_ROLES, true);
        }

        if ($user->hasRole('kadiv')) {
            if ($user->division_id === null) {
                return false;
            }

            if ($module === null) {
                return true;
            }

            return (int) $module->owner_division_id === (int) $user->division_id;
        }

        return false;
    }

    public function canViewModuleCatalog(User $user, ELearningModule $module): bool
    {
        if ($this->isSuperadminOrHr($user) || $user->hasAnyRole(self::TOP_LEADERSHIP_ROLES)) {
            return true;
        }

        if ($user->hasRole('kadiv')) {
            return ($user->division_id !== null && (int) $module->owner_division_id === (int) $user->division_id)
                || (bool) $module->is_public_library;
        }

        if ($user->hasRole('korwil')) {
            return (bool) $module->is_public_library;
        }

        return false;
    }

    public function canManageCourses(User $user): bool
    {
        return $this->isSuperadminOrHr($user);
    }

    public function canSelectCourseModules(User $user, ?ELearningCourse $course = null): bool
    {
        if ($this->isSuperadminOrHr($user)) {
            return true;
        }

        if (! $user->hasRole('kadiv') || $user->division_id === null) {
            return false;
        }

        if ($course === null) {
            return true;
        }

        return $course->courseDivisions()
            ->where('division_id', $user->division_id)
            ->exists();
    }

    public function canAssignTo(User $assigner, User $assignee): bool
    {
        if (! $assignee->is_active) {
            return false;
        }

        if ($this->isSuperadminOrHr($assigner)) {
            return true;
        }

        if ($assigner->hasAnyRole(self::TOP_LEADERSHIP_ROLES)) {
            return true;
        }

        if ($assigner->hasRole('kadiv')) {
            if ($assigner->division_id === null) {
                return false;
            }

            if ($assignee->hasAnyRole(['korwil', 'manager', 'fo'])) {
                return true;
            }

            return $assignee->hasRole('staff')
                && (int) $assigner->division_id === (int) $assignee->division_id;
        }

        if ($assigner->hasRole('korwil')) {
            if (! $assignee->hasAnyRole(['manager', 'fo'])) {
                return false;
            }

            $korwilBranchIds = $assigner->branches()->where('branches.is_active', true)->pluck('branches.id');
            if ($korwilBranchIds->isEmpty()) {
                return false;
            }

            return $assignee->branchAssignments()
                ->whereIn('branch_id', $korwilBranchIds)
                ->where('is_active', true)
                ->whereHas('branch', fn (Builder $query) => $query->where('is_active', true))
                ->exists();
        }

        return false;
    }

    public function subordinateScope(User $user): Builder
    {
        if ($this->isSuperadminOrHr($user)) {
            return User::query()->where('is_active', true);
        }

        if ($user->hasAnyRole(self::TOP_LEADERSHIP_ROLES)) {
            return User::query()->where('is_active', true);
        }

        if ($user->hasRole('kadiv')) {
            if ($user->division_id === null) {
                return User::query()->whereRaw('1 = 0');
            }

            $divisionId = (int) $user->division_id;

            return User::query()
                ->where('is_active', true)
                ->where(function (Builder $query) use ($divisionId): void {
                    $query->role(['fo', 'manager', 'korwil'])
                        ->orWhere(function (Builder $staffQuery) use ($divisionId): void {
                            $staffQuery->role('staff')->where('division_id', $divisionId);
                        });
                });
        }

        if ($user->hasRole('korwil')) {
            $korwilBranchIds = $user->branches()->where('branches.is_active', true)->pluck('branches.id');
            if ($korwilBranchIds->isEmpty()) {
                return User::query()->whereRaw('1 = 0');
            }

            return User::query()
                ->where('is_active', true)
                ->role(['fo', 'manager'])
                ->whereHas('branchAssignments', function (Builder $query) use ($korwilBranchIds): void {
                    $query->whereIn('branch_id', $korwilBranchIds)
                        ->where('is_active', true)
                        ->whereHas('branch', fn (Builder $branchQuery) => $branchQuery->where('is_active', true));
                });
        }

        return User::query()->whereRaw('1 = 0');
    }

    public function monitoringScope(User $user): Builder
    {
        if ($this->canMonitorAllRoles($user)) {
            return User::query();
        }

        if ($user->hasRole('korwil')) {
            $korwilBranchIds = $user->branches()->pluck('branches.id');
            if ($korwilBranchIds->isEmpty()) {
                return User::query()->whereRaw('1 = 0');
            }

            return User::query()
                ->where('is_active', true)
                ->role(['fo', 'manager'])
                ->whereHas('branchAssignments', function (Builder $query) use ($korwilBranchIds): void {
                    $query->whereIn('branch_id', $korwilBranchIds)
                        ->where('is_active', true)
                        ->whereHas('branch', fn (Builder $branchQuery) => $branchQuery->where('is_active', true));
                });
        }

        if ($user->hasAnyRole(['staff', 'finance', 'marketing'])) {
            return User::query()->where('is_active', true)->role(self::FIELD_ROLES);
        }

        if ($this->isAreaManagerOnly($user)) {
            $branchIds = $user->managedBranches()->pluck('branches.id');
            if ($branchIds->isEmpty()) {
                $branchIds = $user->branches()->pluck('branches.id');
            }
            if ($branchIds->isEmpty()) {
                return User::query()->whereRaw('1 = 0');
            }

            return User::query()
                ->where('is_active', true)
                ->role('fo')
                ->whereHas('branchAssignments', function (Builder $query) use ($branchIds): void {
                    $query->whereIn('branch_id', $branchIds)
                        ->where('is_active', true)
                        ->whereHas('branch', fn (Builder $branchQuery) => $branchQuery->where('is_active', true));
                });
        }

        return User::query()->whereKey($user->id);
    }

    /** @return list<string> */
    public function monitoringRoleOptions(User $user): array
    {
        if ($this->canMonitorAllRoles($user)) {
            return self::ALL_ROLES;
        }

        if ($user->hasRole('korwil')) {
            return ['fo', 'manager'];
        }

        if ($user->hasAnyRole(['staff', 'finance', 'marketing'])) {
            return self::FIELD_ROLES;
        }

        if ($this->isAreaManagerOnly($user)) {
            return ['fo'];
        }

        return [];
    }

    public function canMonitorAllRoles(User $user): bool
    {
        return $this->isSuperadminOrHr($user)
            || $user->hasAnyRole(array_merge(self::TOP_LEADERSHIP_ROLES, ['kadiv']));
    }

    /** @return list<string> */
    public function assignmentTargetRoles(User $user): array
    {
        if ($this->isSuperadminOrHr($user) || $user->hasAnyRole(self::TOP_LEADERSHIP_ROLES)) {
            return self::ALL_ROLES;
        }

        if ($user->hasRole('kadiv')) {
            return array_merge(self::FIELD_ROLES, ['staff']);
        }

        if ($user->hasRole('korwil')) {
            return ['fo', 'manager'];
        }

        if ($this->isAreaManagerOnly($user)) {
            return ['fo'];
        }

        if ($user->hasAnyRole(['staff', 'finance', 'marketing'])) {
            return self::FIELD_ROLES;
        }

        return [];
    }

    public function hasGlobalMonitoringAccess(User $user): bool
    {
        return $this->canMonitorAllRoles($user)
            || (! $user->hasRole('korwil') && $user->hasAnyRole(['staff', 'finance', 'marketing']));
    }

    public function canViewEmployeeProfile(User $viewer, User $employee): bool
    {
        if ($this->hasGlobalMonitoringAccess($viewer)) {
            return true;
        }

        if (! $employee->is_active) {
            return false;
        }

        if ($viewer->hasRole('korwil')) {
            if (! $employee->hasAnyRole(['manager', 'fo'])) {
                return false;
            }

            $branchIds = $viewer->branches()->where('branches.is_active', true)->pluck('branches.id');
        } elseif ($this->isAreaManagerOnly($viewer)) {
            if (! $employee->hasRole('fo')) {
                return false;
            }

            $branchIds = $viewer->managedBranches()->where('branches.is_active', true)->pluck('branches.id');
            if ($branchIds->isEmpty()) {
                $branchIds = $viewer->branches()->where('branches.is_active', true)->pluck('branches.id');
            }
        } else {
            return false;
        }

        return $branchIds->isNotEmpty()
            && $employee->branchAssignments()
                ->whereIn('branch_id', $branchIds)
                ->whereHas('branch', fn (Builder $query) => $query->where('is_active', true))
                ->exists();
    }

    public function canViewLearnerProfile(User $viewer, User|ELearningAssignment $target): bool
    {
        if ($target instanceof User) {
            return $this->canViewEmployeeProfile($viewer, $target);
        }

        if ($target->user !== null) {
            return $this->canViewEmployeeProfile($viewer, $target->user);
        }

        if ($this->hasGlobalMonitoringAccess($viewer)) {
            return true;
        }

        if ($target->assigned_branch_id === null) {
            return false;
        }

        if ($viewer->hasRole('korwil')) {
            return in_array($target->participant_role_snapshot, ['fo', 'manager'], true)
                && $viewer->branches()
                    ->where('branches.is_active', true)
                    ->where('branches.id', $target->assigned_branch_id)
                    ->exists();
        }

        if ($this->isAreaManagerOnly($viewer)) {
            if ($target->participant_role_snapshot !== 'fo') {
                return false;
            }

            $branchIds = $viewer->managedBranches()->where('branches.is_active', true)->pluck('branches.id');
            if ($branchIds->isEmpty()) {
                $branchIds = $viewer->branches()->where('branches.is_active', true)->pluck('branches.id');
            }

            return $branchIds->contains((int) $target->assigned_branch_id);
        }

        return false;
    }

    public function canSuperviseAssignment(User $user, ELearningAssignment $assignment): bool
    {
        if ($this->isSuperadminOrHr($user)) {
            return true;
        }

        if ((int) $assignment->assigned_by_user_id === (int) $user->id) {
            return true;
        }

        if ($user->hasAnyRole(self::TOP_LEADERSHIP_ROLES)) {
            if (in_array($assignment->assigned_by_role, self::TOP_LEADERSHIP_ROLES, true)) {
                return true;
            }

            return $assignment->user !== null && $this->canAssignTo($user, $assignment->user);
        }

        if ($user->hasRole('kadiv')) {
            if ($user->division_id === null) {
                return false;
            }

            $divisionId = (int) $user->division_id;

            if ($assignment->assignable_type === ELearningModule::class && $assignment->assignable !== null) {
                if ((int) $assignment->assignable->owner_division_id === $divisionId) {
                    return true;
                }
            }

            if ($assignment->user !== null && (int) $assignment->user->division_id === $divisionId) {
                return true;
            }

            return $assignment->assigned_by_role === 'kadiv'
                && $assignment->assignedBy !== null
                && (int) $assignment->assignedBy->division_id === $divisionId;
        }

        if ($user->hasRole('korwil')) {
            if ((int) $assignment->assigned_by_user_id === (int) $user->id) {
                return true;
            }

            return $assignment->assigned_by_role === 'korwil'
                && $assignment->assigned_branch_id !== null
                && $user->branches()->where('branches.id', $assignment->assigned_branch_id)->exists();
        }

        return false;
    }

    public function canResetAttempt(User $user, ELearningAssignment $assignment): bool
    {
        if ($assignment->status !== 'failed') {
            return false;
        }

        if (! $this->isHr($user) && ! $user->hasRole('superadmin')
            && $user->hasAnyRole(['staff', 'finance', 'marketing'])) {
            return false;
        }

        return $this->canGradeAssignment($user, $assignment);
    }

    public function canGradeAssignment(User $user, ELearningAssignment $assignment): bool
    {
        if ($user->hasRole('superadmin') || $this->isHr($user)) {
            return true;
        }

        if ($assignment->assigned_by_user_id !== null
            && (int) $assignment->assigned_by_user_id === (int) $user->id) {
            return true;
        }

        $owners = collect([$assignment->assignable]);
        if ($assignment->assignable instanceof ELearningModule && $assignment->parent?->assignable instanceof ELearningCourse) {
            $owners->push($assignment->parent->assignable);
        }

        return $owners->contains(function ($owner) use ($user): bool {
            if (! $owner instanceof ELearningModule && ! $owner instanceof ELearningCourse) {
                return false;
            }
            if (! $user->hasRole($owner->owner_role)) {
                return false;
            }

            return $owner->owner_division_id === null
                || (int) $user->division_id === (int) $owner->owner_division_id;
        });
    }

    public function canCancelAssignment(User $user, ELearningAssignment $assignment): bool
    {
        if ($assignment->status !== 'assigned') {
            return false;
        }

        return $this->isSuperadminOrHr($user)
            || ($assignment->assigned_by_user_id !== null && (int) $assignment->assigned_by_user_id === (int) $user->id);
    }

    public function canExcuseAssignment(User $user, ELearningAssignment $assignment): bool
    {
        if ($this->isSuperadminOrHr($user)) {
            return true;
        }

        if ($user->hasAnyRole(['fo', 'manager'])) {
            return false;
        }

        if ($assignment->assigned_by_user_id !== null
            && (int) $assignment->assigned_by_user_id === (int) $user->id) {
            return true;
        }

        $owners = collect([$assignment->assignable]);
        if ($assignment->assignable instanceof ELearningModule && $assignment->parent?->assignable instanceof ELearningCourse) {
            $owners->push($assignment->parent->assignable);
        }

        return $owners->contains(function ($owner) use ($user): bool {
            if (! $owner instanceof ELearningModule && ! $owner instanceof ELearningCourse) {
                return false;
            }
            if (! $user->hasRole($owner->owner_role)) {
                return false;
            }

            return $owner->owner_division_id === null
                || (int) $user->division_id === (int) $owner->owner_division_id;
        });
    }

    public function canViewMonitoring(User $user): bool
    {
        return $this->isSuperadminOrHr($user)
            || $user->hasAnyRole(array_merge(self::TOP_LEADERSHIP_ROLES, ['kadiv', 'korwil', 'manager', 'staff', 'finance', 'marketing']));
    }

    public function canAccessAssignmentWorkspace(User $user): bool
    {
        return $this->isSuperadminOrHr($user)
            || $user->hasAnyRole(array_merge(self::TOP_LEADERSHIP_ROLES, ['kadiv', 'korwil']));
    }

    public function canAccessModuleBank(User $user): bool
    {
        return $this->isSuperadminOrHr($user)
            || $user->hasAnyRole(array_merge(self::TOP_LEADERSHIP_ROLES, ['kadiv', 'korwil']));
    }
}
