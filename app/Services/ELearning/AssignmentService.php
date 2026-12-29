<?php

namespace App\Services\ELearning;

use App\Models\Branch;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignmentService
{
    private const MAX_SEQUENCE_RETRIES = 3;

    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly TimezoneResolverService $timezoneResolver
    ) {}

    public function sentAssignmentsQuery(User $supervisor, array $filters = []): Builder
    {
        $query = ELearningAssignment::query()
            ->with([
                'user',
                'assignable' => fn (\Illuminate\Database\Eloquent\Relations\MorphTo $morphTo) => $morphTo->morphWith([
                    ELearningModule::class => [
                        'assessments' => fn ($q) => $q->where('type', 'post_test')->where('is_active', true),
                    ],
                ]),
                'parent.assignable',
                'assignedBranch',
                'assignedBy',
            ])
            ->where('assignable_type', ELearningModule::class);

        if (! $this->permissions->isSuperadminOrHr($supervisor)) {
            if ($supervisor->hasAnyRole(ELearningPermissionService::TOP_LEADERSHIP_ROLES)) {
                $subordinateIds = $this->permissions->subordinateScope($supervisor)->select('id');
                $query->where(function (Builder $q) use ($supervisor, $subordinateIds): void {
                    $q->where('assigned_by_user_id', $supervisor->id)
                        ->orWhereIn('user_id', $subordinateIds);
                });
            } elseif ($supervisor->hasRole('kadiv')) {
                $divisionId = $supervisor->division_id;
                $query->where(function (Builder $q) use ($supervisor, $divisionId): void {
                    $q->where('assigned_by_user_id', $supervisor->id);
                    if ($divisionId !== null) {
                        $q->orWhereHas('user', fn (Builder $uq) => $uq->where('division_id', $divisionId))
                            ->orWhereIn('assignable_id', ELearningModule::where('owner_division_id', $divisionId)->select('id'));
                    }
                });
            } elseif ($supervisor->hasRole('korwil')) {
                $korwilBranches = $supervisor->branches()->pluck('branches.id');
                $query->where(function (Builder $q) use ($supervisor, $korwilBranches): void {
                    $q->where('assigned_by_user_id', $supervisor->id);
                    if ($korwilBranches->isNotEmpty()) {
                        $q->orWhere(function (Builder $bq) use ($korwilBranches): void {
                            $bq->where('assigned_by_role', 'korwil')
                                ->whereIn('assigned_branch_id', $korwilBranches);
                        });
                    }
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if (! empty($filters['status'])) {
            if ($filters['status'] === 'overdue') {
                $query->overdue();
            } else {
                $query->where('status', $filters['status']);
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search): void {
                $q->where('participant_name_snapshot', 'like', "%{$search}%")
                    ->orWhere('participant_branch_snapshot', 'like', "%{$search}%");
            });
        }

        return $query->orderByDesc('assigned_at')->orderByDesc('id');
    }

    public function assignableModules(User $assigner)
    {
        $query = ELearningModule::query()
            ->where('is_active', true)
            ->with([
                'division',
                'ownerDivision',
                'assessments' => fn ($assessment) => $assessment
                    ->where('type', 'post_test')
                    ->where('is_active', true)
                    ->withCount('activeQuestions'),
            ])
            ->orderBy('title');

        if ($this->permissions->isSuperadminOrHr($assigner) || $assigner->hasAnyRole(ELearningPermissionService::TOP_LEADERSHIP_ROLES)) {
            return $query->get();
        }

        if ($assigner->hasRole('kadiv')) {
            $divisionId = $assigner->division_id;

            return $query->where(function (Builder $q) use ($divisionId): void {
                if ($divisionId !== null) {
                    $q->where('owner_division_id', $divisionId)
                        ->orWhere('is_public_library', true);
                } else {
                    $q->where('is_public_library', true);
                }
            })->get();
        }

        if ($assigner->hasRole('korwil')) {
            return $query->where('is_public_library', true)->get();
        }

        return collect();
    }

    /**
     * Assign a standalone module to one or more subordinate users.
     *
     * @param  array<int, int|string>  $recipientIds
     * @param  array<int|string, int|string|null>  $branchSelections  map of user_id => branch_id
     * @return array<int, ELearningAssignment>
     */
    public function assignStandaloneModule(
        User $assigner,
        ELearningModule $module,
        array $recipientIds,
        array $branchSelections = [],
        ?string $dueDateInput = null
    ): array {
        if (! $module->is_active) {
            throw ValidationException::withMessages([
                'module_id' => 'Modul yang dipilih sudah tidak aktif.',
            ]);
        }

        if (! $this->permissions->canViewModuleCatalog($assigner, $module)) {
            throw ValidationException::withMessages([
                'module_id' => 'Anda tidak memiliki akses untuk menugaskan modul ini.',
            ]);
        }

        $cleanIds = array_values(array_unique(array_map('intval', $recipientIds)));
        if ($cleanIds === []) {
            throw ValidationException::withMessages([
                'user_ids' => 'Pilih minimal 1 peserta penerima tugas.',
            ]);
        }

        $recipients = User::query()
            ->whereIn('id', $cleanIds)
            ->with(['roles', 'branches' => fn ($q) => $q->orderBy('branches.id')])
            ->get()
            ->keyBy('id');

        if ($recipients->count() !== count($cleanIds)) {
            throw ValidationException::withMessages([
                'user_ids' => 'Terdapat peserta yang tidak ditemukan.',
            ]);
        }

        // Validate hierarchy & multi-branch explicit branch selections upfront
        $resolvedTargets = [];
        foreach ($cleanIds as $recipientId) {
            /** @var User $recipient */
            $recipient = $recipients->get($recipientId);

            if (! $this->permissions->canAssignTo($assigner, $recipient)) {
                throw ValidationException::withMessages([
                    'user_ids' => "Anda tidak berwenang menugaskan materi ke {$recipient->name}.",
                ]);
            }

            $rawBranchId = $branchSelections[$recipientId] ?? $branchSelections[(string) $recipientId] ?? null;
            $explicitBranchId = $rawBranchId !== null && $rawBranchId !== '' ? (int) $rawBranchId : null;

            $branch = $this->resolveAndValidateTargetBranch($assigner, $recipient, $explicitBranchId);
            $branchTimezone = $this->timezoneResolver->resolveForBranch($branch);
            $dueDate = $this->timezoneResolver->parseDueDateInBranch($dueDateInput, $branchTimezone);

            $resolvedTargets[] = [
                'user' => $recipient,
                'branch' => $branch,
                'due_date' => $dueDate,
            ];
        }

        $hasActivePreTest = $module->assessments()
            ->where('type', 'pre_test')
            ->where('is_active', true)
            ->exists();

        $assignerRole = $this->permissions->primaryRole($assigner);
        $created = [];

        foreach ($resolvedTargets as $target) {
            $created[] = $this->createStandaloneAssignmentWithRetry(
                $assigner,
                $assignerRole,
                $module,
                $target['user'],
                $target['branch'],
                $target['due_date'],
                $hasActivePreTest
            );
        }

        return $created;
    }

    /**
     * Atomic sequence calculation inside DB::transaction() + lockForUpdate()
     * with duplicate-key QueryException retry (max 3 attempts).
     */
    public function createStandaloneAssignmentWithRetry(
        User $assigner,
        string $assignerRole,
        ELearningModule $module,
        User $recipient,
        ?Branch $branch,
        ?\Carbon\Carbon $dueDate,
        bool $hasActivePreTest
    ): ELearningAssignment {
        $recipientRole = $this->permissions->primaryRole($recipient);

        for ($attempt = 1; $attempt <= self::MAX_SEQUENCE_RETRIES; $attempt++) {
            try {
                return DB::transaction(function () use (
                    $assigner,
                    $assignerRole,
                    $module,
                    $recipient,
                    $recipientRole,
                    $branch,
                    $dueDate,
                    $hasActivePreTest
                ): ELearningAssignment {
                    $maxSequence = ELearningAssignment::query()
                        ->where('user_id', $recipient->id)
                        ->where('parent_assignment_key', 0)
                        ->where('assignable_type', ELearningModule::class)
                        ->where('assignable_id', $module->id)
                        ->lockForUpdate()
                        ->max('assignment_sequence');

                    $nextSequence = ((int) $maxSequence) + 1;

                    return ELearningAssignment::create([
                        'user_id' => $recipient->id,
                        'participant_name_snapshot' => $recipient->name,
                        'participant_role_snapshot' => $recipientRole,
                        'participant_branch_snapshot' => $branch?->name,
                        'parent_assignment_id' => null,
                        'parent_assignment_key' => 0,
                        'assignable_type' => ELearningModule::class,
                        'assignable_id' => $module->id,
                        'assignment_sequence' => $nextSequence,
                        'module_version' => $module->version ?? 1,
                        'assigned_by_user_id' => $assigner->id,
                        'assigned_by_name_snapshot' => $assigner->name,
                        'assigned_by_role' => $assignerRole,
                        'assigned_branch_id' => $branch?->id,
                        'assigned_at' => now(),
                        'due_date' => $dueDate,
                        'status' => $hasActivePreTest ? 'pre_test_pending' : 'assigned',
                    ]);
                });
            } catch (QueryException $e) {
                if (! $this->isDuplicateKeyException($e) || $attempt >= self::MAX_SEQUENCE_RETRIES) {
                    throw $e;
                }
            }
        }

        throw new \RuntimeException('Gagal membuat penugasan E-Learning setelah 3 percobaan.');
    }

    public function cancelAssignment(User $actor, ELearningAssignment $assignment): void
    {
        $isOwnerOrAdmin = $this->permissions->isSuperadminOrHr($actor)
            || ($assignment->assigned_by_user_id !== null && (int) $assignment->assigned_by_user_id === (int) $actor->id);

        if (! $isOwnerOrAdmin) {
            throw new AuthorizationException('Anda tidak berwenang membatalkan penugasan ini.');
        }

        DB::transaction(function () use ($assignment): void {
            /** @var ELearningAssignment $locked */
            $locked = ELearningAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

            if (
                $locked->status !== 'assigned'
                || $locked->material_opened_at !== null
                || $locked->attempts()->exists()
                || $locked->watchLogs()->exists()
            ) {
                throw ValidationException::withMessages([
                    'assignment' => 'Penugasan hanya dapat dibatalkan saat masih berstatus assigned dan belum dikerjakan peserta.',
                ]);
            }

            $locked->delete();
        });
    }

    private function resolveAndValidateTargetBranch(User $assigner, User $recipient, ?int $explicitBranchId): ?Branch
    {
        if ($this->timezoneResolver->requiresExplicitBranch($recipient) && $explicitBranchId === null) {
            throw ValidationException::withMessages([
                "branch_ids.{$recipient->id}" => "Pilih cabang target secara eksplisit untuk {$recipient->name} (pengguna multi-cabang).",
            ]);
        }

        if ($explicitBranchId !== null) {
            $branch = $recipient->branches()->where('branches.id', $explicitBranchId)->first();
            if (! $branch) {
                throw ValidationException::withMessages([
                    "branch_ids.{$recipient->id}" => "Cabang yang dipilih tidak aktif pada profil {$recipient->name}.",
                ]);
            }

            if ($assigner->hasRole('korwil') && ! $this->permissions->isSuperadminOrHr($assigner)) {
                $korwilHasBranch = $assigner->branches()->where('branches.id', $explicitBranchId)->exists();
                if (! $korwilHasBranch) {
                    throw ValidationException::withMessages([
                        "branch_ids.{$recipient->id}" => "Cabang {$branch->name} bukan wilayah binaan Korwil Anda.",
                    ]);
                }
            }

            return $branch;
        }

        return $this->timezoneResolver->resolveBranchForAssignment($recipient, null);
    }

    private function isDuplicateKeyException(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $message = $e->getMessage();

        return in_array($sqlState, ['23000', '23505'], true)
            || str_contains($message, 'UNIQUE constraint failed')
            || str_contains($message, 'Duplicate entry');
    }
}
