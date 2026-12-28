<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningWatchLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LearningPlayerService
{
    public const HEARTBEAT_JITTER_SECONDS = 5;

    public function learnerAssignmentsQuery(User $learner, array $filters = []): Builder
    {
        $query = ELearningAssignment::query()
            ->where('user_id', $learner->id)
            ->whereNull('parent_assignment_id')
            ->with(['assignable', 'assignedBranch', 'children.assignable']);

        $statusFilter = $filters['status'] ?? '';
        if ($statusFilter === 'active') {
            $query->whereNotIn('status', ['passed', 'excused']);
        } elseif ($statusFilter === 'overdue') {
            $query->overdue();
        } elseif ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        return $query->orderByRaw("CASE WHEN status = 'passed' THEN 1 ELSE 0 END")
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderByDesc('assigned_at');
    }

    /**
     * Load division groups and items for a parent Course assignment without filtering out
     * deactivated modules (is_active = false never blocks existing assignments).
     *
     * @return array{course: ELearningCourse, divisions: Collection, total_mandatory: int, passed_mandatory: int}
     */
    public function courseOverview(ELearningAssignment $courseAssignment): array
    {
        /** @var ELearningCourse $course */
        $course = $courseAssignment->assignable()->with([
            'courseDivisions.division',
            'items' => fn ($q) => $q->orderBy('sort_order'),
            'items.module',
            'items.division',
        ])->firstOrFail();

        $childAssignments = $courseAssignment->children()
            ->with(['assignable', 'assignedBranch'])
            ->get()
            ->keyBy('assignable_id');

        $mandatoryModuleIds = $course->items
            ->where('is_mandatory', true)
            ->pluck('module_id')
            ->all();

        $passedMandatory = $childAssignments
            ->filter(fn (ELearningAssignment $a): bool => in_array($a->assignable_id, $mandatoryModuleIds, true) && $a->status === 'passed')
            ->count();

        $divisions = $course->courseDivisions->map(function ($cd) use ($course, $childAssignments): array {
            $items = $course->items->where('division_id', $cd->division_id)->values();
            $passedCount = $items->filter(function (ELearningCourseItem $item) use ($childAssignments): bool {
                $child = $childAssignments->get($item->module_id);

                return $child !== null && $child->status === 'passed';
            })->count();

            return [
                'division' => $cd->division,
                'items_count' => $items->count(),
                'passed_count' => $passedCount,
            ];
        });

        return [
            'course' => $course,
            'divisions' => $divisions,
            'total_mandatory' => count($mandatoryModuleIds),
            'passed_mandatory' => $passedMandatory,
        ];
    }

    /**
     * Lazy-load items for a single division inside a learner's Course assignment.
     *
     * @return Collection<int, array{item: ELearningCourseItem, module: ELearningModule, assignment: ?ELearningAssignment}>
     */
    public function courseDivisionModules(ELearningAssignment $courseAssignment, int $divisionId): Collection
    {
        /** @var ELearningCourse $course */
        $course = $courseAssignment->assignable()->firstOrFail();

        $items = $course->items()
            ->where('division_id', $divisionId)
            ->with('module')
            ->orderBy('sort_order')
            ->get();

        $childAssignments = $courseAssignment->children()
            ->where('assignable_type', ELearningModule::class)
            ->whereIn('assignable_id', $items->pluck('module_id'))
            ->with(['assignedBranch', 'assignedBy'])
            ->get()
            ->keyBy('assignable_id');

        return $items->map(function (ELearningCourseItem $item) use ($childAssignments): array {
            return [
                'item' => $item,
                'module' => $item->module,
                'assignment' => $childAssignments->get($item->module_id),
            ];
        });
    }

    public function markMaterialOpened(ELearningAssignment $assignment): ELearningAssignment
    {
        if ($assignment->status === 'pre_test_pending') {
            return $assignment;
        }

        $now = now()->setTimezone(config('app.timezone'));
        $updates = [];
        if ($assignment->material_opened_at === null) {
            $updates['material_opened_at'] = $now;
        }
        if ($assignment->status === 'assigned') {
            $updates['status'] = 'in_progress';
        }

        if ($updates !== []) {
            $assignment->update($updates);
            $assignment->refresh();
        }

        if ($assignment->parent_assignment_id) {
            ELearningAssignment::query()
                ->whereKey($assignment->parent_assignment_id)
                ->where('status', 'assigned')
                ->update(['status' => 'in_progress']);
        }

        return $assignment;
    }

    /**
     * Server-validated YouTube heartbeat + chronological ELearningWatchLog session recording.
     *
     * @return array{watch_log_id: int, max_watched_seconds: int, watched_seconds: int, is_completed_session: bool}
     */
    public function recordYoutubeHeartbeat(
        ELearningAssignment $assignment,
        int $currentTimeSeconds,
        ?int $watchLogId = null,
        bool $ended = false,
        ?int $reportedDurationSeconds = null
    ): array {
        if ($assignment->assignable_type !== ELearningModule::class) {
            throw ValidationException::withMessages(['assignment' => 'Penugasan ini bukan modul video.']);
        }

        if ($assignment->status === 'pre_test_pending') {
            throw ValidationException::withMessages(['assignment' => 'Selesaikan Pre-Test terlebih dahulu sebelum menonton materi.']);
        }

        $currentTimeSeconds = max(0, $currentTimeSeconds);

        return DB::transaction(function () use ($assignment, $currentTimeSeconds, $watchLogId, $ended, $reportedDurationSeconds): array {
            $now = now()->setTimezone(config('app.timezone'));

            /** @var ELearningAssignment $lockedAssignment */
            $lockedAssignment = ELearningAssignment::query()
                ->whereKey($assignment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAssignment->material_opened_at === null) {
                $lockedAssignment->material_opened_at = $now;
            }
            if ($lockedAssignment->status === 'assigned') {
                $lockedAssignment->status = 'in_progress';
            }

            /** @var ELearningModule $module */
            $module = $lockedAssignment->assignable;

            if ($watchLogId !== null) {
                /** @var ELearningWatchLog|null $watchLog */
                $watchLog = ELearningWatchLog::query()
                    ->where('id', $watchLogId)
                    ->where('assignment_id', $lockedAssignment->id)
                    ->lockForUpdate()
                    ->first();

                if (! $watchLog) {
                    throw ValidationException::withMessages(['watch_log_id' => 'Sesi pemutaran tidak valid.']);
                }

                $refField = $watchLog->ended_at !== null ? 'ended_at' : 'started_at';
                $referenceTime = $this->parseStoredAppTimestamp($watchLog, $refField);
                $realElapsed = max(0, (int) $referenceTime->diffInSeconds($now));
                $maxAllowedPosition = $lockedAssignment->max_watched_seconds + $realElapsed + self::HEARTBEAT_JITTER_SECONDS;

                if ($currentTimeSeconds > $maxAllowedPosition) {
                    throw ValidationException::withMessages([
                        'current_time' => 'Lonjakan waktu pemutaran melebihi durasi nyata. Pemutaran tidak boleh dipercepat atau dilewati.',
                    ]);
                }

                $addedSeconds = $realElapsed;
                $watchLog->ended_at = $now;
                $startedTime = $this->parseStoredAppTimestamp($watchLog, 'started_at');
                $watchLog->duration_seconds = max($watchLog->duration_seconds, (int) $startedTime->diffInSeconds($now));
                if ($ended) {
                    $watchLog->is_completed_session = true;
                }
                $watchLog->save();
            } else {
                $sinceOpen = $lockedAssignment->material_opened_at
                    ? max(0, (int) $this->parseStoredAppTimestamp($lockedAssignment, 'material_opened_at')->diffInSeconds($now))
                    : 0;
                $maxAllowedInitial = $lockedAssignment->max_watched_seconds + $sinceOpen + self::HEARTBEAT_JITTER_SECONDS;

                if ($currentTimeSeconds > $maxAllowedInitial) {
                    throw ValidationException::withMessages([
                        'current_time' => 'Lonjakan waktu pemutaran awal tidak valid.',
                    ]);
                }

                $addedSeconds = min($currentTimeSeconds, $sinceOpen + self::HEARTBEAT_JITTER_SECONDS);

                $watchLog = ELearningWatchLog::create([
                    'assignment_id' => $lockedAssignment->id,
                    'started_at' => $now,
                    'ended_at' => $now,
                    'duration_seconds' => 0,
                    'is_completed_session' => $ended,
                ]);
            }

            $effectiveDuration = $this->resolveEffectiveYoutubeDuration($module, $reportedDurationSeconds);
            $cappedPosition = $effectiveDuration !== null
                ? min($currentTimeSeconds, $effectiveDuration)
                : $currentTimeSeconds;

            $lockedAssignment->max_watched_seconds = max($lockedAssignment->max_watched_seconds, $cappedPosition);
            $lockedAssignment->watched_seconds += max(0, $addedSeconds);
            $lockedAssignment->save();

            return [
                'watch_log_id' => $watchLog->id,
                'max_watched_seconds' => $lockedAssignment->max_watched_seconds,
                'watched_seconds' => $lockedAssignment->watched_seconds,
                'is_completed_session' => (bool) $watchLog->is_completed_session,
            ];
        });
    }

    /**
     * Validate content completion rules (YouTube ended/duration, PDF/Canva min duration,
     * Zoom passcode + min duration) and transition to post_test_pending or passed.
     */
    public function completeMaterial(
        ELearningAssignment $assignment,
        ?string $zoomPasscode = null,
        ?int $reportedDurationSeconds = null
    ): ELearningAssignment {
        if ($assignment->assignable_type !== ELearningModule::class) {
            throw ValidationException::withMessages(['assignment' => 'Penugasan ini bukan modul materi.']);
        }

        if ($assignment->status === 'pre_test_pending') {
            throw ValidationException::withMessages(['assignment' => 'Selesaikan Pre-Test terlebih dahulu.']);
        }

        if ($assignment->status === 'failed') {
            throw ValidationException::withMessages(['assignment' => 'Kuota percobaan telah habis. Hubungi pemberi penugasan atau HR.']);
        }

        if ($assignment->is_overdue) {
            throw ValidationException::withMessages(['assignment' => 'Tenggat waktu penugasan telah berakhir. Hubungi pemberi penugasan atau HR.']);
        }

        if (in_array($assignment->status, ['post_test_pending', 'waiting_essay_review', 'passed'], true)) {
            return $assignment;
        }

        /** @var ELearningModule $module */
        $module = $assignment->assignable;

        $this->assertContentCompletionRequirements($assignment, $module, $zoomPasscode, $reportedDurationSeconds);

        return DB::transaction(function () use ($assignment, $module): ELearningAssignment {
            /** @var ELearningAssignment $locked */
            $locked = ELearningAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

            $activePostTest = $module->assessments()
                ->where('type', 'post_test')
                ->where('is_active', true)
                ->withCount('activeQuestions')
                ->first();

            if ($activePostTest && $activePostTest->active_questions_count > 0) {
                $locked->update(['status' => 'post_test_pending']);
            } else {
                $this->passWithoutPostTest($locked);
            }

            return $locked->fresh();
        });
    }

    public function passWithoutPostTest(ELearningAssignment $assignment): ELearningAssignment
    {
        $assignment->update([
            'status' => 'passed',
            'completed_at' => $assignment->status === 'passed'
                ? ($assignment->completed_at ?? now())
                : now(),
            'best_post_test_score' => null,
            'pg_score' => null,
            'essay_score' => null,
            'final_score' => null,
            'certificate_code' => $assignment->certificate_code ?? $this->generateUniqueCertificateCode(),
        ]);

        $this->propagateParentCourseCompletion($assignment->fresh());

        return $assignment->fresh();
    }

    public function propagateParentCourseCompletion(ELearningAssignment $childAssignment): void
    {
        if (! $childAssignment->parent_assignment_id) {
            return;
        }

        /** @var ELearningAssignment|null $parent */
        $parent = ELearningAssignment::query()
            ->whereKey($childAssignment->parent_assignment_id)
            ->lockForUpdate()
            ->first();

        if (! $parent || $parent->assignable_type !== ELearningCourse::class) {
            return;
        }

        $course = ELearningCourse::find($parent->assignable_id);
        if (! $course) {
            return;
        }

        $mandatoryModuleIds = $course->items()
            ->where('is_mandatory', true)
            ->pluck('module_id');

        $children = $parent->children()
            ->where(function ($q) use ($mandatoryModuleIds): void {
                $q->whereIn('assignable_id', $mandatoryModuleIds)
                    ->orWhere('is_replacement', true);
            })
            ->get();

        $nonExcusedChildren = $children->reject(fn (ELearningAssignment $c): bool => $c->status === 'excused');

        if ($nonExcusedChildren->contains('status', 'failed')) {
            $parent->update(['status' => 'failed']);

            return;
        }

        $allMandatoryPassed = $mandatoryModuleIds->isNotEmpty()
            && $children->whereIn('assignable_id', $mandatoryModuleIds)->count() === $mandatoryModuleIds->count()
            && $nonExcusedChildren->every(fn (ELearningAssignment $c): bool => $c->status === 'passed');

        if ($allMandatoryPassed) {
            $parent->update([
                'status' => 'passed',
                'completed_at' => now(),
                'certificate_code' => $parent->certificate_code ?? $this->generateUniqueCertificateCode(),
            ]);
        } elseif (in_array($parent->status, ['assigned', 'failed'], true)) {
            $parent->update(['status' => 'in_progress']);
        }
    }

    public function generateUniqueCertificateCode(): string
    {
        $year = now()->format('Y');

        do {
            $code = 'CERT-INTIRA-'.$year.'-'.Str::upper(Str::random(6));
        } while (ELearningAssignment::query()->where('certificate_code', $code)->exists());

        return $code;
    }

    private function assertContentCompletionRequirements(
        ELearningAssignment $assignment,
        ELearningModule $module,
        ?string $zoomPasscode,
        ?int $reportedDurationSeconds = null
    ): void {
        if ($module->content_type === 'assessment_only') {
            return;
        }

        if ($module->content_type === 'youtube') {
            $hasCompletedSession = $assignment->watchLogs()
                ->where('is_completed_session', true)
                ->exists();

            if (! $hasCompletedSession) {
                throw ValidationException::withMessages([
                    'content' => 'Tonton video YouTube hingga selesai terlebih dahulu sebelum melanjutkan.',
                ]);
            }

            $realDuration = $this->resolveEffectiveYoutubeDuration($module, $reportedDurationSeconds)
                ?? ((int) $module->min_duration_seconds > 0 ? (int) $module->min_duration_seconds : null);

            if ($realDuration !== null && $realDuration > 0) {
                $minimumWatched = $realDuration * 0.90;
                if ($assignment->watched_seconds < $minimumWatched) {
                    throw ValidationException::withMessages([
                        'content' => 'Total durasi tonton video belum mencapai 90% dari durasi nyata video.',
                    ]);
                }
            }

            return;
        }

        if (in_array($module->content_type, ['pdf', 'canva', 'zoom'], true)) {
            $minDuration = (int) $module->min_duration_seconds;
            if ($minDuration > 0) {
                $now = now()->setTimezone(config('app.timezone'));
                $elapsed = $assignment->material_opened_at
                    ? (int) $this->parseStoredAppTimestamp($assignment, 'material_opened_at')->diffInSeconds($now)
                    : 0;

                if ($elapsed < $minDuration) {
                    $remaining = $minDuration - $elapsed;
                    throw ValidationException::withMessages([
                        'content' => "Materi belum mencapai durasi baca minimal ({$remaining} detik tersisa).",
                    ]);
                }
            }
        }

        if ($module->content_type === 'zoom' && ! empty($module->zoom_passcode)) {
            $provided = trim((string) $zoomPasscode);
            if ($provided === '' || ! hash_equals(trim((string) $module->zoom_passcode), $provided)) {
                throw ValidationException::withMessages([
                    'zoom_passcode' => 'Kode kehadiran (Passcode Zoom) tidak sesuai atau belum diisi.',
                ]);
            }
        }
    }

    private function resolveEffectiveYoutubeDuration(ELearningModule $module, ?int $reportedDurationSeconds): ?int
    {
        $stored = $module->youtube_duration_seconds !== null ? (int) $module->youtube_duration_seconds : null;
        $reported = ($reportedDurationSeconds !== null && $reportedDurationSeconds > 0) ? $reportedDurationSeconds : null;

        if ($reported !== null && $stored !== null) {
            // Accept precise player.getDuration() when within a sane range of configured duration
            return $reported >= (int) floor($stored * 0.5) ? $reported : $stored;
        }

        return $reported ?? $stored;
    }

    private function parseStoredAppTimestamp(ELearningAssignment|ELearningWatchLog $model, string $attribute): Carbon
    {
        $raw = $model->getRawOriginal($attribute);
        if (is_string($raw) && $raw !== '') {
            return Carbon::parse($raw, config('app.timezone'));
        }

        return $model->getAttribute($attribute)->copy()->setTimezone(config('app.timezone'));
    }
}
