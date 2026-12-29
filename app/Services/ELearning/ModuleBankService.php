<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ModuleBankService
{
    public const MAX_PDF_KB = 15360; // 15 MB

    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly TimezoneResolverService $timezoneResolver,
    ) {}

    public function visibleModulesQuery(User $user, array $filters = []): Builder
    {
        $query = ELearningModule::query()
            ->with(['division', 'ownerDivision', 'creator', 'assessments' => function ($q): void {
                $q->where('is_active', true)->withCount('activeQuestions');
            }]);

        $statusFilter = $filters['status'] ?? 'active';
        if ($user->hasRole('korwil') && ! $this->permissions->isSuperadminOrHr($user)) {
            $query->where('is_active', true)->where('is_public_library', true);
        } else {
            if ($statusFilter === 'inactive') {
                $query->where('is_active', false);
            } elseif ($statusFilter !== 'all') {
                $query->where('is_active', true);
            }

            if ($user->hasRole('kadiv') && ! $this->permissions->isHr($user)) {
                $divisionId = $user->division_id;
                $query->where(function (Builder $q) use ($divisionId): void {
                    if ($divisionId !== null) {
                        $q->where('owner_division_id', $divisionId)
                            ->orWhere('is_public_library', true);
                    } else {
                        $q->where('is_public_library', true);
                    }
                });
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['content_type'])) {
            $query->where('content_type', $filters['content_type']);
        }

        if (! empty($filters['division_id'])) {
            $query->where(function (Builder $q) use ($filters): void {
                $q->where('division_id', (int) $filters['division_id'])
                    ->orWhere('owner_division_id', (int) $filters['division_id']);
            });
        }

        $sort = $filters['sort'] ?? 'updated_desc';

        return match ($sort) {
            'created_desc' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'title_asc' => $query->orderBy('title')->orderByDesc('id'),
            default => $query->orderByDesc('updated_at')->orderByDesc('id'),
        };
    }

    public function validatePdfUpload(UploadedFile $file): void
    {
        Validator::make(
            ['pdf_file' => $file],
            ['pdf_file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.self::MAX_PDF_KB]],
            [
                'pdf_file.max' => 'Ukuran file PDF maksimal 15 MB.',
                'pdf_file.mimes' => 'Unggah berkas PDF yang valid.',
                'pdf_file.mimetypes' => 'Unggah berkas PDF yang valid.',
            ]
        )->validate();

        $header = @file_get_contents($file->getPathname(), false, null, 0, 5);
        if ($header !== '%PDF-') {
            throw ValidationException::withMessages([
                'pdf_file' => 'Isi berkas bukan dokumen PDF yang valid.',
            ]);
        }
    }

    public function storePrivatePdf(UploadedFile $file): string
    {
        $this->validatePdfUpload($file);

        $disk = Storage::disk('local');
        $filename = Str::uuid()->toString().'.pdf';
        $stored = $disk->putFileAs('e-learning/modules', $file, $filename);

        if (! $stored) {
            throw new RuntimeException('Gagal menyimpan file PDF modul.');
        }

        return $stored;
    }

    public function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'modul-elearning';
        $candidate = $base;
        $suffix = 2;

        while (
            ELearningModule::query()
                ->where('slug', $candidate)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    public function generateClonedSlug(string $oldSlug, int $newVersion): string
    {
        $base = preg_replace('/-v\d+(?:-\d+)?$/', '', $oldSlug) ?: $oldSlug;
        $candidate = "{$base}-v{$newVersion}";
        $suffix = 2;

        while (ELearningModule::query()->where('slug', $candidate)->exists()) {
            $candidate = "{$base}-v{$newVersion}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    public static function bumpVersionLabel(string $current, string $tier): string
    {
        $parts = explode('.', trim($current));
        $major = max(1, (int) ($parts[0] ?? 1));
        $minor = max(0, (int) ($parts[1] ?? 0));
        $patch = max(0, (int) ($parts[2] ?? 0));

        return match ($tier) {
            'patch' => "{$major}.{$minor}.".($patch + 1),
            'minor' => "{$major}.".($minor + 1).'.0',
            'major' => ($major + 1).'.0.0',
            default => throw ValidationException::withMessages([
                'version_tier' => 'Tingkat versi tidak valid. Pilih Kecil, Sedang, atau Besar.',
            ]),
        };
    }

    public function bumpModuleVersionForQuestionSync(ELearningModule $module, string $defaultNote = 'Pembaruan soal / evaluasi'): ELearningModule
    {
        $note = trim((string) ($module->version_note ?? ''));

        $module->update([
            'version_label' => self::bumpVersionLabel($module->version_label, 'minor'),
            'version_note' => $note !== '' ? $note : $defaultNote,
        ]);

        return $module->fresh();
    }

    public function eligibleIncompleteLearnersQuery(ELearningModule $module): Builder
    {
        return ELearningAssignment::query()
            ->where('assignable_type', ELearningModule::class)
            ->where('assignable_id', $module->id)
            ->whereNotNull('user_id')
            ->whereHas('user', fn (Builder $q) => $q->where('is_active', true))
            ->whereNotIn('status', ['passed', 'waiting_essay_review', 'excused']);
    }

    public function requiresCloneOnEdit(ELearningModule $module): bool
    {
        if ($module->assignments()->exists()) {
            return true;
        }

        return $module->courseItems()
            ->whereHas('course', fn (Builder $q) => $q->where('status', 'published'))
            ->exists();
    }

    public function createModule(User $actor, array $data, ?UploadedFile $pdfFile = null): ELearningModule
    {
        $storedPath = null;
        if (($data['content_type'] ?? null) === 'pdf') {
            if ($pdfFile === null) {
                throw ValidationException::withMessages([
                    'pdf_file' => 'File PDF wajib diunggah untuk tipe materi PDF.',
                ]);
            }
            $storedPath = $this->storePrivatePdf($pdfFile);
        }

        try {
            return DB::transaction(function () use ($actor, $data, $storedPath): ELearningModule {
                $isNonHrKadiv = $actor->hasRole('kadiv') && ! $this->permissions->isHr($actor);
                $ownerRole = $isNonHrKadiv ? 'kadiv' : $this->permissions->primaryRole($actor);
                $ownerDivisionId = $isNonHrKadiv
                    ? $actor->division_id
                    : ($data['owner_division_id'] ?? $data['division_id'] ?? $actor->division_id);
                $divisionId = $data['division_id'] ?? $ownerDivisionId;

                return ELearningModule::create([
                    'title' => trim((string) $data['title']),
                    'slug' => $this->generateUniqueSlug((string) $data['title']),
                    'description' => $data['description'] ?? null,
                    'division_id' => $divisionId ? (int) $divisionId : null,
                    'content_type' => $data['content_type'],
                    'content_url' => $this->resolveContentUrl($data),
                    'file_path' => $data['content_type'] === 'pdf' ? $storedPath : null,
                    'zoom_passcode' => $data['content_type'] === 'zoom' ? ($data['zoom_passcode'] ?? null) : null,
                    'min_duration_seconds' => $this->resolveMinDuration($data),
                    'youtube_duration_seconds' => $data['content_type'] === 'youtube' && ! empty($data['youtube_duration_seconds'])
                        ? (int) $data['youtube_duration_seconds']
                        : null,
                    'is_public_library' => (bool) ($data['is_public_library'] ?? false),
                    'version' => 1,
                    'version_label' => '1.0.0',
                    'version_note' => null,
                    'owner_role' => $ownerRole,
                    'owner_division_id' => $ownerDivisionId ? (int) $ownerDivisionId : null,
                    'created_by' => $actor->id,
                    'is_active' => true,
                ]);
            });
        } catch (\Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }
    }

    /**
     * @return array{module: ELearningModule, cloned: bool}
     */
    public function updateModule(User $actor, ELearningModule $module, array $data, ?UploadedFile $pdfFile = null): array
    {
        $newContentType = $data['content_type'];
        $storedPath = null;

        if ($newContentType === 'pdf' && $pdfFile !== null) {
            $storedPath = $this->storePrivatePdf($pdfFile);
        } elseif ($newContentType === 'pdf' && empty($module->file_path)) {
            throw ValidationException::withMessages([
                'pdf_file' => 'File PDF wajib diunggah untuk tipe materi PDF.',
            ]);
        }

        try {
            $result = DB::transaction(function () use ($actor, $module, $data, $newContentType, $storedPath): array {
                /** @var ELearningModule $locked */
                $locked = ELearningModule::query()->whereKey($module->id)->lockForUpdate()->firstOrFail();
                $isNonHrKadiv = $actor->hasRole('kadiv') && ! $this->permissions->isHr($actor);

                $divisionId = $data['division_id'] ?? $locked->division_id;
                $ownerDivisionId = $isNonHrKadiv
                    ? $actor->division_id
                    : ($data['owner_division_id'] ?? $divisionId ?? $locked->owner_division_id);

                $resolvedContentUrl = $this->resolveContentUrl($data);
                $resolvedZoomPasscode = $newContentType === 'zoom' ? ($data['zoom_passcode'] ?? null) : null;
                $resolvedMinDuration = $this->resolveMinDuration($data);
                $resolvedYtDuration = $newContentType === 'youtube' && ! empty($data['youtube_duration_seconds'])
                    ? (int) $data['youtube_duration_seconds']
                    : null;
                $resolvedPublicLibrary = (bool) ($data['is_public_library'] ?? false);
                $resolvedVersionNote = isset($data['version_note']) && trim((string) $data['version_note']) !== ''
                    ? trim((string) $data['version_note'])
                    : null;

                if (! $this->requiresCloneOnEdit($locked)) {
                    $oldFilePath = $locked->file_path;
                    $resolvedFilePath = $newContentType === 'pdf'
                        ? ($storedPath ?? $locked->file_path)
                        : null;

                    $locked->update([
                        'title' => trim((string) $data['title']),
                        'description' => $data['description'] ?? null,
                        'division_id' => $divisionId ? (int) $divisionId : null,
                        'owner_division_id' => $ownerDivisionId ? (int) $ownerDivisionId : null,
                        'content_type' => $newContentType,
                        'content_url' => $resolvedContentUrl,
                        'file_path' => $resolvedFilePath,
                        'zoom_passcode' => $resolvedZoomPasscode,
                        'min_duration_seconds' => $resolvedMinDuration,
                        'youtube_duration_seconds' => $resolvedYtDuration,
                        'is_public_library' => $resolvedPublicLibrary,
                        'version_label' => $locked->version_label ?: '1.0.0',
                        'version_note' => $resolvedVersionNote ?? $locked->version_note,
                    ]);

                    return [
                        'module' => $locked->fresh(),
                        'cloned' => false,
                        'purge_candidate' => ($oldFilePath && $oldFilePath !== $resolvedFilePath) ? $oldFilePath : null,
                    ];
                }

                $versionTier = (string) ($data['version_tier'] ?? 'minor');
                if (! in_array($versionTier, ['patch', 'minor', 'major'], true)) {
                    throw ValidationException::withMessages([
                        'version_tier' => 'Tingkat versi tidak valid. Pilih Kecil, Sedang, atau Besar.',
                    ]);
                }

                $nonTypoChanged = $newContentType !== $locked->content_type
                    || $resolvedContentUrl !== $locked->content_url
                    || $storedPath !== null
                    || $resolvedZoomPasscode !== $locked->zoom_passcode
                    || $resolvedMinDuration !== (int) $locked->min_duration_seconds
                    || $resolvedYtDuration !== ($locked->youtube_duration_seconds !== null ? (int) $locked->youtube_duration_seconds : null)
                    || ($divisionId ? (int) $divisionId : null) !== ($locked->division_id ? (int) $locked->division_id : null)
                    || ($ownerDivisionId ? (int) $ownerDivisionId : null) !== ($locked->owner_division_id ? (int) $locked->owner_division_id : null)
                    || $resolvedPublicLibrary !== (bool) $locked->is_public_library;

                if ($versionTier === 'patch') {
                    if ($nonTypoChanged) {
                        throw ValidationException::withMessages([
                            'version_tier' => 'Perubahan materi, tipe, durasi, divisi, atau pengaturan pustaka wajib memilih versi Sedang (+0.1.0) atau Besar (+1.0.0).',
                        ]);
                    }

                    $locked->update([
                        'title' => trim((string) $data['title']),
                        'description' => $data['description'] ?? null,
                        'version_label' => self::bumpVersionLabel($locked->version_label, 'patch'),
                        'version_note' => $resolvedVersionNote ?? $locked->version_note,
                    ]);

                    return [
                        'module' => $locked->fresh(),
                        'cloned' => false,
                        'purge_candidate' => null,
                    ];
                }

                // Clone-on-Edit: deactivate old row (leave old file_path intact!), insert incremented version
                $newVersion = $locked->version + 1;
                $newVersionLabel = self::bumpVersionLabel($locked->version_label, $versionTier);
                $newSlug = $this->generateClonedSlug($locked->slug, $newVersion);
                $clonedFilePath = $newContentType === 'pdf'
                    ? ($storedPath ?? $locked->file_path)
                    : null;

                $locked->update(['is_active' => false]);

                $cloned = ELearningModule::create([
                    'title' => trim((string) $data['title']),
                    'slug' => $newSlug,
                    'description' => $data['description'] ?? null,
                    'division_id' => $divisionId ? (int) $divisionId : null,
                    'content_type' => $newContentType,
                    'content_url' => $resolvedContentUrl,
                    'file_path' => $clonedFilePath,
                    'zoom_passcode' => $resolvedZoomPasscode,
                    'min_duration_seconds' => $resolvedMinDuration,
                    'youtube_duration_seconds' => $resolvedYtDuration,
                    'is_public_library' => $resolvedPublicLibrary,
                    'version' => $newVersion,
                    'version_label' => $newVersionLabel,
                    'version_note' => $resolvedVersionNote,
                    'owner_role' => $locked->owner_role,
                    'owner_division_id' => $ownerDivisionId ? (int) $ownerDivisionId : null,
                    'created_by' => $actor->id,
                    'is_active' => true,
                ]);

                $this->cloneActiveAssessments($locked, $cloned);

                // Re-point draft course items only; published course items remain pinned to old module
                ELearningCourseItem::query()
                    ->where('module_id', $locked->id)
                    ->whereHas('course', fn (Builder $q) => $q->where('status', 'draft'))
                    ->update(['module_id' => $cloned->id]);

                $migratedCount = 0;
                $shouldMigrate = ($data['migrate_incomplete'] ?? 'keep') === 'migrate'
                    && $locked->content_type === 'youtube'
                    && $newContentType === 'youtube'
                    && $resolvedContentUrl !== $locked->content_url;

                if ($shouldMigrate) {
                    $rawDueDate = trim((string) ($data['migration_due_date'] ?? ''));
                    if ($rawDueDate === '') {
                        throw ValidationException::withMessages([
                            'migration_due_date' => 'Tenggat baru wajib diisi saat mengalihkan peserta ke versi baru.',
                        ]);
                    }

                    $eligibleAssignments = $this->eligibleIncompleteLearnersQuery($locked)
                        ->with(['user', 'assignedBranch'])
                        ->lockForUpdate()
                        ->get();

                    $actorRole = $this->permissions->primaryRole($actor);

                    foreach ($eligibleAssignments as $oldAssignment) {
                        $tz = $this->timezoneResolver->resolveForAssignment($oldAssignment);
                        $newDueDate = $this->timezoneResolver->parseDueDateInBranch($rawDueDate, $tz);

                        $newAssignment = ELearningAssignment::create([
                            'user_id' => $oldAssignment->user_id,
                            'participant_name_snapshot' => $oldAssignment->participant_name_snapshot,
                            'participant_role_snapshot' => $oldAssignment->participant_role_snapshot,
                            'participant_branch_snapshot' => $oldAssignment->participant_branch_snapshot,
                            'parent_assignment_id' => $oldAssignment->parent_assignment_id,
                            'parent_assignment_key' => $oldAssignment->parent_assignment_key,
                            'assignable_type' => ELearningModule::class,
                            'assignable_id' => $cloned->id,
                            'assignment_sequence' => $oldAssignment->assignment_sequence,
                            'module_version' => $cloned->version,
                            'assigned_by_user_id' => $actor->id,
                            'assigned_by_name_snapshot' => $actor->name,
                            'assigned_by_role' => $actorRole,
                            'assigned_branch_id' => $oldAssignment->assigned_branch_id,
                            'assigned_at' => now(),
                            'due_date' => $newDueDate,
                            'status' => 'assigned',
                            'is_replacement' => true,
                        ]);

                        $oldAssignment->update([
                            'status' => 'excused',
                            'excused_reason' => "Digantikan oleh v{$cloned->version_label} karena pembaruan video",
                            'excused_by_user_id' => $actor->id,
                            'excused_by_name_snapshot' => $actor->name,
                            'excused_at' => now(),
                            'replaced_by_assignment_id' => $newAssignment->id,
                        ]);

                        $migratedCount++;
                    }
                }

                return [
                    'module' => $cloned,
                    'cloned' => true,
                    'migrated_count' => $migratedCount,
                    'purge_candidate' => null,
                ];
            });
        } catch (\Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }

        if (! empty($result['purge_candidate']) && $this->canPurgeFile($result['purge_candidate'])) {
            Storage::disk('local')->delete($result['purge_candidate']);
        }

        return [
            'module' => $result['module'],
            'cloned' => $result['cloned'],
            'migrated_count' => (int) ($result['migrated_count'] ?? 0),
        ];
    }

    public function deactivateModule(ELearningModule $module): void
    {
        $module->update(['is_active' => false]);
    }

    public function canPurgeFile(?string $filePath): bool
    {
        if (! $filePath) {
            return false;
        }

        $stillInActiveModule = ELearningModule::query()
            ->where('is_active', true)
            ->where('file_path', $filePath)
            ->exists();

        if ($stillInActiveModule) {
            return false;
        }

        $moduleIdsUsingFile = ELearningModule::query()
            ->where('file_path', $filePath)
            ->pluck('id');

        if ($moduleIdsUsingFile->isEmpty()) {
            return true;
        }

        $usedByNonFinalAssignment = ELearningAssignment::query()
            ->where('assignable_type', ELearningModule::class)
            ->whereIn('assignable_id', $moduleIdsUsingFile)
            ->whereIn('status', ELearningAssignment::NON_FINAL_STATUSES)
            ->exists();

        return ! $usedByNonFinalAssignment;
    }

    private function cloneActiveAssessments(ELearningModule $source, ELearningModule $target): void
    {
        $assessments = $source->assessments()
            ->where('is_active', true)
            ->with(['activeQuestions.options'])
            ->get();

        foreach ($assessments as $assessment) {
            $clonedAssessment = ELearningAssessment::create([
                'module_id' => $target->id,
                'type' => $assessment->type,
                'passing_grade' => $assessment->passing_grade,
                'max_attempts' => $assessment->max_attempts,
                'time_limit_minutes' => $assessment->time_limit_minutes,
                'shuffle_questions' => $assessment->shuffle_questions,
                'shuffle_options' => $assessment->shuffle_options,
                'is_active' => true,
            ]);

            foreach ($assessment->activeQuestions as $question) {
                $clonedQuestion = ELearningQuestion::create([
                    'assessment_id' => $clonedAssessment->id,
                    'question_type' => $question->question_type,
                    'question_text' => $question->question_text,
                    'points' => $question->points,
                    'grading_guide' => $question->grading_guide,
                    'sort_order' => $question->sort_order,
                    'is_active' => true,
                ]);

                foreach ($question->options as $option) {
                    ELearningQuestionOption::create([
                        'question_id' => $clonedQuestion->id,
                        'option_text' => $option->option_text,
                        'is_correct' => $option->is_correct,
                    ]);
                }
            }
        }
    }

    private function resolveContentUrl(array $data): ?string
    {
        if (in_array($data['content_type'] ?? '', ['youtube', 'canva', 'zoom'], true)) {
            $url = trim((string) ($data['content_url'] ?? ''));

            return $url !== '' ? $url : null;
        }

        return null;
    }

    private function resolveMinDuration(array $data): int
    {
        if (($data['content_type'] ?? '') === 'assessment_only') {
            return 0;
        }

        return max(0, (int) ($data['min_duration_seconds'] ?? 30));
    }
}
