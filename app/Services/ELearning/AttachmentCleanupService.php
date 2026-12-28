<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Models\ELearning\ELearningModule;
use Illuminate\Support\Facades\Storage;

class AttachmentCleanupService
{
    /** @return array<int, array<string, mixed>> */
    public function inventory(): array
    {
        $disk = Storage::disk('local');
        $paths = collect(array_merge(
            $disk->allFiles('e-learning/modules'),
            $disk->allFiles('e-learning/answers'),
        ))->unique()->values();

        return $paths->map(function (string $path) use ($disk): array {
            $modules = ELearningModule::query()->where('file_path', $path)->get(['id', 'title', 'is_active']);
            $moduleIds = $modules->pluck('id');
            $isReferencedByActiveModule = $modules->contains(fn (ELearningModule $module): bool => $module->is_active);
            $isReferencedByUnfinishedModuleAssignment = $moduleIds->isNotEmpty()
                && ELearningAssignment::query()
                    ->where('assignable_type', ELearningModule::class)
                    ->whereIn('assignable_id', $moduleIds)
                    ->where('status', '!=', 'passed')
                    ->exists();
            $isReferencedByUnfinishedAnswer = ELearningAttemptAnswer::query()
                ->where('file_path', $path)
                ->whereHas('attempt.assignment', fn ($assignment) => $assignment->where('status', '!=', 'passed'))
                ->exists();
            $blocked = $isReferencedByActiveModule
                || $isReferencedByUnfinishedModuleAssignment
                || $isReferencedByUnfinishedAnswer;
            $source = str_starts_with($path, 'e-learning/modules/') ? 'Lampiran modul' : 'Jawaban peserta';

            $reasons = [];
            if ($isReferencedByActiveModule) {
                $reasons[] = 'Masih dirujuk modul aktif';
            }
            if ($isReferencedByUnfinishedModuleAssignment) {
                $reasons[] = 'Modul masih memiliki penugasan yang belum lulus';
            }
            if ($isReferencedByUnfinishedAnswer) {
                $reasons[] = 'Jawaban terkait penugasan yang belum lulus';
            }

            return [
                'path' => $path,
                'source' => $source,
                'size' => $disk->size($path),
                'modified_at' => $disk->lastModified($path),
                'eligible' => ! $blocked,
                'reasons' => $reasons,
                'module_titles' => $modules->pluck('title')->all(),
                'answer_count' => ELearningAttemptAnswer::query()->where('file_path', $path)->count(),
            ];
        })->all();
    }

    /**
     * @param array<int, string> $paths
     * @return array{deleted: array<int, string>, skipped: array<int, string>}
     */
    public function purge(array $paths): array
    {
        $disk = Storage::disk('local');
        $eligiblePaths = collect($this->inventory())
            ->where('eligible', true)
            ->pluck('path')
            ->flip();
        $deleted = [];
        $skipped = [];

        foreach (array_values(array_unique($paths)) as $path) {
            if (! $eligiblePaths->has($path)
                || (! str_starts_with($path, 'e-learning/modules/') && ! str_starts_with($path, 'e-learning/answers/'))
                || ! $disk->exists($path)) {
                $skipped[] = $path;
                continue;
            }

            if ($disk->delete($path)) {
                $deleted[] = $path;
            } else {
                $skipped[] = $path;
            }
        }

        return compact('deleted', 'skipped');
    }
}
