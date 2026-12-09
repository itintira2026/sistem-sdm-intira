<?php

namespace App\Services\ELearning;

use App\Models\Division;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseDivision;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseEventService
{
    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly TimezoneResolverService $timezoneResolver
    ) {}

    public function visibleCoursesQuery(User $user, array $filters = []): Builder
    {
        $query = ELearningCourse::query()
            ->where('is_active', true)
            ->with(['creator', 'courseDivisions.division', 'items.module'])
            ->withCount(['courseDivisions', 'items']);

        if ($user->hasRole('korwil') && ! $this->permissions->isSuperadminOrHr($user) && ! $user->hasRole('kadiv')) {
            $query->whereIn('target_role', ELearningPermissionService::FIELD_ROLES);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['target_role'])) {
            $query->where('target_role', $filters['target_role']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function createCourse(User $actor, array $data): ELearningCourse
    {
        $divisionIds = array_values(array_unique(array_map('intval', $data['division_ids'] ?? [])));
        if ($divisionIds === []) {
            throw ValidationException::withMessages([
                'division_ids' => 'Pilih minimal 1 divisi untuk mengisi modul Event.',
            ]);
        }

        return DB::transaction(function () use ($actor, $data, $divisionIds): ELearningCourse {
            $course = ELearningCourse::create([
                'title' => trim((string) $data['title']),
                'description' => $data['description'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'target_role' => $data['target_role'],
                'module_selection_deadline' => ! empty($data['module_selection_deadline'])
                    ? $data['module_selection_deadline']
                    : null,
                'status' => 'draft',
                'owner_role' => $this->permissions->primaryRole($actor),
                'owner_division_id' => $actor->division_id,
                'created_by' => $actor->id,
                'is_active' => true,
            ]);

            foreach ($divisionIds as $divisionId) {
                ELearningCourseDivision::create([
                    'course_id' => $course->id,
                    'division_id' => $divisionId,
                    'is_completed' => false,
                ]);
            }

            return $course->load(['courseDivisions.division']);
        });
    }

    public function updateCourse(ELearningCourse $course, array $data): ELearningCourse
    {
        if ($course->status === 'archived') {
            throw ValidationException::withMessages([
                'course' => 'Event yang sudah diarsipkan tidak dapat diubah.',
            ]);
        }

        return DB::transaction(function () use ($course, $data): ELearningCourse {
            /** @var ELearningCourse $locked */
            $locked = ELearningCourse::query()->whereKey($course->id)->lockForUpdate()->firstOrFail();

            $updatePayload = [
                'title' => trim((string) $data['title']),
                'description' => $data['description'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'module_selection_deadline' => ! empty($data['module_selection_deadline'])
                    ? $data['module_selection_deadline']
                    : null,
            ];

            if ($locked->status === 'draft' && ! empty($data['target_role'])) {
                $updatePayload['target_role'] = $data['target_role'];
            }

            $locked->update($updatePayload);

            if ($locked->status === 'draft' && isset($data['division_ids'])) {
                $divisionIds = array_values(array_unique(array_map('intval', $data['division_ids'])));
                if ($divisionIds === []) {
                    throw ValidationException::withMessages([
                        'division_ids' => 'Pilih minimal 1 divisi untuk mengisi modul Event.',
                    ]);
                }

                // Remove unselected divisions (along with their draft items)
                $removedDivisionIds = $locked->courseDivisions()
                    ->whereNotIn('division_id', $divisionIds)
                    ->pluck('division_id');

                if ($removedDivisionIds->isNotEmpty()) {
                    $locked->items()->whereIn('division_id', $removedDivisionIds)->delete();
                    $locked->courseDivisions()->whereIn('division_id', $removedDivisionIds)->delete();
                }

                foreach ($divisionIds as $divisionId) {
                    ELearningCourseDivision::firstOrCreate(
                        ['course_id' => $locked->id, 'division_id' => $divisionId],
                        ['is_completed' => false]
                    );
                }
            }

            return $locked->fresh(['courseDivisions.division', 'items.module']);
        });
    }

    public function syncDivisionModules(
        User $actor,
        ELearningCourse $course,
        int $divisionId,
        array $selectedModuleIds,
        array $mandatoryMap = []
    ): void {
        if ($course->status !== 'draft') {
            throw ValidationException::withMessages([
                'course' => 'Modul hanya dapat dipilih saat Event masih berstatus draft.',
            ]);
        }

        $isHrOrAdmin = $this->permissions->isSuperadminOrHr($actor);
        if (! $isHrOrAdmin) {
            if (! $actor->hasRole('kadiv') || (int) $actor->division_id !== $divisionId) {
                throw ValidationException::withMessages([
                    'division_id' => 'Anda hanya diperbolehkan memilih modul pada tab divisi Anda sendiri.',
                ]);
            }

            if ($course->module_selection_deadline !== null && now()->greaterThan($course->module_selection_deadline)) {
                throw ValidationException::withMessages([
                    'deadline' => 'Tenggat pemilihan modul divisi telah berakhir. Hubungi HR untuk perpanjangan tenggat.',
                ]);
            }
        }

        $courseDivision = $course->courseDivisions()->where('division_id', $divisionId)->first();
        if (! $courseDivision) {
            throw ValidationException::withMessages([
                'division_id' => 'Divisi ini tidak diundang dalam Event.',
            ]);
        }

        $moduleIds = array_values(array_unique(array_map('intval', $selectedModuleIds)));

        if ($moduleIds !== []) {
            $validModules = ELearningModule::query()
                ->whereIn('id', $moduleIds)
                ->where('is_active', true)
                ->get();

            if ($validModules->count() !== count($moduleIds)) {
                throw ValidationException::withMessages([
                    'module_ids' => 'Terdapat modul yang tidak aktif atau tidak ditemukan.',
                ]);
            }

            if (! $isHrOrAdmin) {
                $foreignModule = $validModules->first(
                    fn (ELearningModule $m): bool => (int) $m->owner_division_id !== $divisionId
                );
                if ($foreignModule !== null) {
                    throw ValidationException::withMessages([
                        'module_ids' => "Modul \"{$foreignModule->title}\" bukan milik divisi Anda.",
                    ]);
                }
            }

            $duplicateInOtherDivision = $course->items()
                ->whereIn('module_id', $moduleIds)
                ->where('division_id', '!=', $divisionId)
                ->exists();

            if ($duplicateInOtherDivision) {
                throw ValidationException::withMessages([
                    'module_ids' => 'Salah satu modul sudah dipilih pada tab divisi lain dalam Event ini.',
                ]);
            }
        }

        DB::transaction(function () use ($actor, $course, $courseDivision, $divisionId, $moduleIds, $mandatoryMap): void {
            $course->items()->where('division_id', $divisionId)->delete();

            $baseSortOrder = ((int) $course->items()->max('sort_order')) + 1;
            foreach ($moduleIds as $index => $moduleId) {
                $isMandatory = array_key_exists($moduleId, $mandatoryMap)
                    ? filter_var($mandatoryMap[$moduleId], FILTER_VALIDATE_BOOLEAN)
                    : true;

                ELearningCourseItem::create([
                    'course_id' => $course->id,
                    'module_id' => $moduleId,
                    'division_id' => $divisionId,
                    'sort_order' => $baseSortOrder + $index,
                    'is_mandatory' => $isMandatory,
                ]);
            }

            $completed = $moduleIds !== [];
            $courseDivision->update([
                'is_completed' => $completed,
                'completed_by_user_id' => $completed ? $actor->id : null,
                'completed_at' => $completed ? now() : null,
            ]);
        });
    }

    /**
     * Publish the Event, populate locked_module_version, and distribute assignments
     * to all active users matching $course->target_role.
     *
     * @return array{course: ELearningCourse, distributed_users: int}
     */
    public function publishCourse(User $actor, ELearningCourse $course): array
    {
        if (! $this->permissions->canManageCourses($actor)) {
            throw ValidationException::withMessages([
                'course' => 'Hanya HR atau Superadmin yang dapat menerbitkan Event.',
            ]);
        }

        return DB::transaction(function () use ($actor, $course): array {
            /** @var ELearningCourse $lockedCourse */
            $lockedCourse = ELearningCourse::query()
                ->whereKey($course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCourse->status !== 'draft') {
                throw ValidationException::withMessages([
                    'course' => 'Hanya Event berstatus draft yang dapat diterbitkan.',
                ]);
            }

            $items = $lockedCourse->items()
                ->with(['module.assessments' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('sort_order')
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'course' => 'Event belum memiliki modul terpilih dari divisi manapun. Pilih minimal 1 modul sebelum Publish.',
                ]);
            }

            foreach ($items as $item) {
                $item->update([
                    'locked_module_version' => $item->module->version ?? 1,
                ]);
            }

            $lockedCourse->update(['status' => 'published']);

            $targetUsers = User::query()
                ->where('is_active', true)
                ->role($lockedCourse->target_role)
                ->with(['branches' => fn ($q) => $q->orderBy('branches.id')])
                ->get();

            $distributed = $this->distributeToParticipants($actor, $lockedCourse, $items, $targetUsers);

            return [
                'course' => $lockedCourse->fresh(['courseDivisions.division', 'items.module']),
                'distributed_users' => $distributed,
            ];
        });
    }

    public function lateJoinerCandidates(ELearningCourse $course): Collection
    {
        if ($course->status !== 'published') {
            return collect();
        }

        $enrolledIds = ELearningAssignment::query()
            ->where('assignable_type', ELearningCourse::class)
            ->where('assignable_id', $course->id)
            ->whereNull('parent_assignment_id')
            ->whereNotNull('user_id')
            ->select('user_id');

        return User::query()
            ->where('is_active', true)
            ->role($course->target_role)
            ->whereNotIn('id', $enrolledIds)
            ->with(['branches' => fn ($q) => $q->orderBy('branches.id')])
            ->orderBy('name')
            ->get();
    }

    /**
     * Enroll late-joining active users matching target_role into a published Course
     * without duplicating existing root assignments.
     */
    public function enrollLateJoiners(User $actor, ELearningCourse $course, array $userIds, ?string $customDueDateInput = null): int
    {
        if (! $this->permissions->canManageCourses($actor)) {
            throw ValidationException::withMessages([
                'course' => 'Hanya HR atau Superadmin yang dapat menambahkan peserta susulan.',
            ]);
        }

        $cleanIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($cleanIds === []) {
            throw ValidationException::withMessages([
                'user_ids' => 'Pilih minimal 1 peserta susulan.',
            ]);
        }

        return DB::transaction(function () use ($actor, $course, $cleanIds, $customDueDateInput): int {
            /** @var ELearningCourse $lockedCourse */
            $lockedCourse = ELearningCourse::query()
                ->whereKey($course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCourse->status !== 'published') {
                throw ValidationException::withMessages([
                    'course' => 'Peserta susulan hanya dapat ditambahkan ke Event yang sudah diterbitkan.',
                ]);
            }

            $existingUserIds = ELearningAssignment::query()
                ->where('assignable_type', ELearningCourse::class)
                ->where('assignable_id', $lockedCourse->id)
                ->whereNull('parent_assignment_id')
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->all();

            $candidates = User::query()
                ->whereIn('id', $cleanIds)
                ->whereNotIn('id', $existingUserIds)
                ->where('is_active', true)
                ->role($lockedCourse->target_role)
                ->with(['branches' => fn ($q) => $q->orderBy('branches.id')])
                ->get();

            if ($candidates->isEmpty()) {
                return 0;
            }

            $items = $lockedCourse->items()
                ->with(['module.assessments' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('sort_order')
                ->get();

            return $this->distributeToParticipants($actor, $lockedCourse, $items, $candidates, $customDueDateInput);
        });
    }

    private function distributeToParticipants(
        User $actor,
        ELearningCourse $lockedCourse,
        Collection $items,
        Collection $participants,
        ?string $customDueDateInput = null
    ): int {
        $actorRole = $this->permissions->primaryRole($actor);
        $distributed = 0;

        foreach ($participants as $participant) {
            $branch = $participant->branches->first();
            $branchTimezone = $this->timezoneResolver->resolveForBranch($branch);
            $effectiveDateString = $customDueDateInput !== null && trim($customDueDateInput) !== ''
                ? trim($customDueDateInput)
                : ($lockedCourse->end_date ? $lockedCourse->end_date->toDateString() : null);
            $dueDate = $effectiveDateString !== null
                ? $this->timezoneResolver->parseDueDateInBranch($effectiveDateString, $branchTimezone)
                : null;

            $parentAssignment = ELearningAssignment::create([
                'user_id' => $participant->id,
                'participant_name_snapshot' => $participant->name,
                'participant_role_snapshot' => $lockedCourse->target_role,
                'participant_branch_snapshot' => $branch?->name,
                'parent_assignment_id' => null,
                'parent_assignment_key' => 0,
                'assignable_type' => ELearningCourse::class,
                'assignable_id' => $lockedCourse->id,
                'assignment_sequence' => 1,
                'module_version' => 1,
                'assigned_by_user_id' => $actor->id,
                'assigned_by_name_snapshot' => $actor->name,
                'assigned_by_role' => $actorRole,
                'assigned_branch_id' => $branch?->id,
                'assigned_at' => now(),
                'due_date' => $dueDate,
                'status' => 'assigned',
            ]);

            foreach ($items as $item) {
                $hasPreTest = $item->module->assessments->contains('type', 'pre_test');

                ELearningAssignment::create([
                    'user_id' => $participant->id,
                    'participant_name_snapshot' => $participant->name,
                    'participant_role_snapshot' => $lockedCourse->target_role,
                    'participant_branch_snapshot' => $branch?->name,
                    'parent_assignment_id' => $parentAssignment->id,
                    'parent_assignment_key' => $parentAssignment->id,
                    'assignable_type' => ELearningModule::class,
                    'assignable_id' => $item->module_id,
                    'assignment_sequence' => 1,
                    'module_version' => $item->locked_module_version ?? $item->module->version,
                    'assigned_by_user_id' => $actor->id,
                    'assigned_by_name_snapshot' => $actor->name,
                    'assigned_by_role' => $actorRole,
                    'assigned_branch_id' => $branch?->id,
                    'assigned_at' => now(),
                    'due_date' => $dueDate,
                    'status' => $hasPreTest ? 'pre_test_pending' : 'assigned',
                ]);
            }

            $distributed++;
        }

        return $distributed;
    }

    public function archiveCourse(ELearningCourse $course): void
    {
        $course->update(['status' => 'archived']);
    }

    /**
     * Check whether a division in this course is pending past deadline.
     */
    public function isDivisionPendingPastDeadline(ELearningCourse $course, ELearningCourseDivision $courseDivision): bool
    {
        if ($courseDivision->is_completed) {
            return false;
        }

        if ($course->module_selection_deadline === null) {
            return false;
        }

        return now()->greaterThan($course->module_selection_deadline);
    }

    public function eligibleModulesForDivision(User $actor, int $divisionId)
    {
        $query = ELearningModule::query()
            ->where('is_active', true)
            ->orderBy('title');

        if (! $this->permissions->isSuperadminOrHr($actor)) {
            $query->where('owner_division_id', $divisionId);
        } else {
            $query->where(function (Builder $q) use ($divisionId): void {
                $q->where('owner_division_id', $divisionId)
                    ->orWhere('division_id', $divisionId)
                    ->orWhereNull('owner_division_id');
            });
        }

        return $query->get();
    }
}
