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
        private readonly ELearningPermissionService $permissions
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

        return $query->orderByDesc('updated_at')->orderByDesc('id');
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
                        'content_url' => $this->resolveContentUrl($data),
                        'file_path' => $resolvedFilePath,
                        'zoom_passcode' => $newContentType === 'zoom' ? ($data['zoom_passcode'] ?? null) : null,
                        'min_duration_seconds' => $this->resolveMinDuration($data),
                        'youtube_duration_seconds' => $newContentType === 'youtube' && ! empty($data['youtube_duration_seconds'])
                            ? (int) $data['youtube_duration_seconds']
                            : null,
                        'is_public_library' => (bool) ($data['is_public_library'] ?? false),
                    ]);

                    return [
                        'module' => $locked->fresh(),
                        'cloned' => false,
                        'purge_candidate' => ($oldFilePath && $oldFilePath !== $resolvedFilePath) ? $oldFilePath : null,
                    ];
                }

                // Clone-on-Edit: deactivate old row (leave old file_path intact!), insert incremented version
                $newVersion = $locked->version + 1;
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
                    'content_url' => $this->resolveContentUrl($data),
                    'file_path' => $clonedFilePath,
                    'zoom_passcode' => $newContentType === 'zoom' ? ($data['zoom_passcode'] ?? null) : null,
                    'min_duration_seconds' => $this->resolveMinDuration($data),
                    'youtube_duration_seconds' => $newContentType === 'youtube' && ! empty($data['youtube_duration_seconds'])
                        ? (int) $data['youtube_duration_seconds']
                        : null,
                    'is_public_library' => (bool) ($data['is_public_library'] ?? false),
                    'version' => $newVersion,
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

                return [
                    'module' => $cloned,
                    'cloned' => true,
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
