<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use App\Services\ELearning\LearningPlayerService;
use App\Services\ELearning\TimezoneResolverService;
use App\Services\ELearning\YoutubeVerificationService;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LearningSpaceController extends Controller
{
    public function __construct(
        private readonly LearningPlayerService $playerService,
        private readonly TimezoneResolverService $timezoneResolver,
        private readonly YoutubeVerificationService $youtubeVerifier,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $filters = $request->only(['status']);
        $assignments = $this->playerService->learnerAssignmentsQuery($user, $filters)
            ->with([
                'assignable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                    ELearningModule::class => ['division'],
                ]),
                'attempts' => fn ($q) => $q->whereNotNull('submitted_at')
                    ->orderByDesc('attempt_number')
                    ->orderByDesc('id'),
            ])
            ->paginate(24)
            ->withQueryString();

        $collection = $assignments->getCollection();

        $isLockedOut = fn (ELearningAssignment $a): bool => $a->status === 'failed'
            || (! in_array($a->status, ['passed', 'excused'], true) && $a->is_overdue);

        $zoneActive = $collection
            ->filter(fn (ELearningAssignment $a): bool => in_array($a->status, ['in_progress', 'remedial', 'assigned', 'pre_test_pending', 'post_test_pending'], true)
                && ! $isLockedOut($a))
            ->sortBy(function (ELearningAssignment $a): array {
                $progressRank = match ($a->status) {
                    'in_progress', 'remedial', 'post_test_pending' => 0,
                    'pre_test_pending' => 1,
                    default => 2,
                };
                $hasDue = $a->due_date !== null ? 0 : 1;
                $dueTimestamp = $a->due_date?->getTimestamp() ?? PHP_INT_MAX;
                $assignedDesc = -1 * ($a->assigned_at?->getTimestamp() ?? 0);

                return [$progressRank, $hasDue, $dueTimestamp, $assignedDesc, -$a->id];
            })
            ->values();

        $zoneUnderReview = $collection
            ->filter(fn (ELearningAssignment $a): bool => $a->status === 'waiting_essay_review')
            ->values();

        $zoneArchive = $collection
            ->filter(fn (ELearningAssignment $a): bool => in_array($a->status, ['passed', 'excused'], true) || $isLockedOut($a))
            ->values();

        $stickyActiveTask = $zoneActive->first(
            fn (ELearningAssignment $a): bool => in_array($a->status, ['in_progress', 'remedial', 'post_test_pending'], true)
        ) ?? $zoneActive->first();

        return view('e-learning.learn.index', [
            'assignments' => $assignments,
            'zoneActive' => $zoneActive,
            'zoneUnderReview' => $zoneUnderReview,
            'zoneArchive' => $zoneArchive,
            'stickyActiveTask' => $stickyActiveTask,
            'filters' => $filters,
            'timezoneResolver' => $this->timezoneResolver,
        ]);
    }

    public function showCourse(Request $request, ELearningAssignment $assignment)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);
        abort_unless($assignment->assignable_type === ELearningCourse::class, 404);

        $overview = $this->playerService->courseOverview($assignment);
        $firstDivision = $overview['divisions']->first();
        $firstDivisionId = $firstDivision ? (int) $firstDivision['division']->id : 0;
        $initialModules = $firstDivisionId > 0
            ? $this->playerService->courseDivisionModules($assignment, $firstDivisionId)
            : collect();

        return view('e-learning.learn.course', [
            'courseAssignment' => $assignment->load('assignedBranch'),
            'course' => $overview['course'],
            'divisions' => $overview['divisions'],
            'totalMandatory' => $overview['total_mandatory'],
            'passedMandatory' => $overview['passed_mandatory'],
            'firstDivisionId' => $firstDivisionId,
            'initialModules' => $initialModules,
            'timezoneResolver' => $this->timezoneResolver,
        ]);
    }

    public function courseDivision(Request $request, ELearningAssignment $assignment, int $divisionId)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);
        abort_unless($assignment->assignable_type === ELearningCourse::class, 404);

        $modules = $this->playerService->courseDivisionModules($assignment, $divisionId);

        if ($request->wantsJson()) {
            return response()->json([
                'division_id' => $divisionId,
                'modules' => $modules->map(function (array $entry): array {
                    /** @var ELearningModule $mod */
                    $mod = $entry['module'];
                    /** @var ELearningAssignment|null $child */
                    $child = $entry['assignment'];

                    return [
                        'module_id' => $mod->id,
                        'title' => $mod->title,
                        'content_type' => $mod->content_type,
                        'version' => $entry['item']->locked_module_version ?? $mod->version,
                        'is_mandatory' => (bool) $entry['item']->is_mandatory,
                        'assignment_id' => $child?->id,
                        'status' => $child?->status ?? 'assigned',
                        'url' => $child ? route('e-learning-karyawan.learn.module', $child) : null,
                    ];
                })->values(),
            ]);
        }

        return view('e-learning.learn.partials.course-division-items', [
            'modules' => $modules,
            'courseAssignment' => $assignment->loadMissing('assignedBranch'),
            'timezoneResolver' => $this->timezoneResolver,
        ]);
    }

    public function showModule(Request $request, ELearningAssignment $assignment)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);
        abort_unless($assignment->assignable_type === ELearningModule::class, 404);

        $assignment = $this->playerService->markMaterialOpened($assignment);

        /** @var ELearningModule $module */
        $module = $assignment->assignable;

        $hasActivePreTest = $module->assessments()
            ->where('type', 'pre_test')
            ->where('is_active', true)
            ->exists();

        $hasActivePostTest = $module->assessments()
            ->where('type', 'post_test')
            ->where('is_active', true)
            ->exists();

        $hasCompletedWatchSession = $assignment->watchLogs()
            ->where('is_completed_session', true)
            ->exists();

        $loadedAssignment = $assignment->load(['assignedBranch', 'assignedBy', 'parent.children.assignable']);
        $nextEventModule = null;
        if ($loadedAssignment->parent) {
            $nextEventModule = $loadedAssignment->parent->children
                ->first(fn (ELearningAssignment $sibling): bool => (int) $sibling->id !== (int) $loadedAssignment->id
                    && $sibling->assignable_type === ELearningModule::class
                    && $sibling->status !== 'passed');
        }

        return view('e-learning.learn.module', [
            'assignment' => $loadedAssignment,
            'module' => $module,
            'youtubeId' => $this->extractYoutubeId($module->content_url),
            'hasActivePreTest' => $hasActivePreTest,
            'hasActivePostTest' => $hasActivePostTest,
            'hasCompletedWatchSession' => $hasCompletedWatchSession,
            'nextEventModule' => $nextEventModule,
            'timezoneResolver' => $this->timezoneResolver,
        ]);
    }

    public function streamPdf(Request $request, ELearningAssignment $assignment)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);
        abort_unless($assignment->assignable_type === ELearningModule::class, 404);
        abort_unless($assignment->status !== 'pre_test_pending', 403, 'Selesaikan Pre-Test sebelum mengakses materi.');

        /** @var ELearningModule $module */
        $module = $assignment->assignable;

        abort_unless($module && $module->content_type === 'pdf' && $module->file_path, 404, 'Dokumen PDF tidak tersedia.');
        abort_unless(Storage::disk('local')->exists($module->file_path), 404, 'Berkas PDF tidak ditemukan.');

        return Storage::disk('local')->response(
            $module->file_path,
            $module->slug.'.pdf',
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
            ]
        );
    }

    public function heartbeat(Request $request, ELearningAssignment $assignment)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'current_time' => ['required', 'integer', 'min:0'],
            'watch_log_id' => ['nullable', 'integer', 'min:1'],
            'ended' => ['nullable', 'boolean'],
            'video_duration' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $this->playerService->recordYoutubeHeartbeat(
            $assignment,
            (int) $validated['current_time'],
            isset($validated['watch_log_id']) ? (int) $validated['watch_log_id'] : null,
            (bool) ($validated['ended'] ?? false),
            isset($validated['video_duration']) ? (int) $validated['video_duration'] : null
        );

        return response()->json($result);
    }

    public function complete(Request $request, ELearningAssignment $assignment)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);

        $updated = $this->playerService->completeMaterial(
            $assignment,
            $request->input('zoom_passcode'),
            $request->filled('video_duration') ? (int) $request->input('video_duration') : null
        );

        $message = $updated->status === 'passed'
            ? 'Materi selesai dipelajari! Tidak ada soal Post-Test aktif yang perlu dikerjakan, Anda langsung dinyatakan LULUS.'
            : 'Materi selesai dipelajari! Silakan lanjutkan ke tahap Post-Test.';

        if ($updated->status === 'passed' && $updated->parent_assignment_id === null) {
            return redirect()
                ->route('e-learning-karyawan.certificates.index', ['highlight' => $updated->id])
                ->with('success', $message);
        }

        return redirect()
            ->route('e-learning-karyawan.learn.module', $updated)
            ->with('success', $message);
    }

    public function reviewAttempt(Request $request, ELearningAttempt $attempt)
    {
        $attempt->load([
            'assignment.assignable',
            'assignment.parent.assignable',
            'assignment.assignedBranch',
            'assessment.module',
            'answers.question.options',
            'answers.selectedOption',
            'gradedBy',
        ]);

        $assignment = $attempt->assignment;
        abort_unless($assignment && (int) $assignment->user_id === (int) $request->user()->id, 403);
        abort_if($attempt->submitted_at === null && $attempt->status === 'in_progress', 404);

        $answers = $attempt->answers
            ->sortBy(fn (ELearningAttemptAnswer $answer): string => sprintf(
                '%06d-%010d',
                (int) ($answer->question?->sort_order ?? 999999),
                (int) $answer->id
            ))
            ->values();

        $canRevealCorrectAnswers = in_array($assignment->status, ['passed', 'failed'], true);
        $isUnderReview = $attempt->status === 'waiting_review' || $assignment->status === 'waiting_essay_review';

        return view('e-learning.learn.attempt-review', [
            'attempt' => $attempt,
            'assignment' => $assignment,
            'answers' => $answers,
            'canRevealCorrectAnswers' => $canRevealCorrectAnswers,
            'isUnderReview' => $isUnderReview,
            'timezoneResolver' => $this->timezoneResolver,
        ]);
    }

    public function downloadOwnAnswerFile(Request $request, ELearningAttempt $attempt, ELearningAttemptAnswer $answer)
    {
        $assignment = $attempt->assignment;
        abort_unless($assignment && (int) $assignment->user_id === (int) $request->user()->id, 403);
        abort_unless((int) $answer->attempt_id === (int) $attempt->id && $answer->file_path, 404);
        abort_unless(Storage::disk('local')->exists($answer->file_path), 404);

        return Storage::disk('local')->download($answer->file_path, basename($answer->file_path));
    }

    public function reportVideoError(Request $request, ELearningAssignment $assignment)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'error_code' => ['nullable', 'string', 'max:20'],
        ]);

        $code = isset($validated['error_code']) && $validated['error_code'] !== ''
            ? (string) $validated['error_code']
            : 'unknown';

        $now = now();
        $assignment->update([
            'last_video_error_at' => $assignment->last_video_error_at ?? $now,
            'last_video_error_code' => $code,
        ]);

        if ($assignment->assignable_type === ELearningModule::class && $assignment->assignable) {
            $assignment->assignable->update([
                'last_video_error_at' => $now,
                'last_video_error_code' => $code,
            ]);
        }

        return response()->json(['recorded' => true]);
    }

    private function extractYoutubeId(?string $url): ?string
    {
        return $this->youtubeVerifier->extractVideoId($url);
    }
}
