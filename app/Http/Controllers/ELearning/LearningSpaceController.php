<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningModule;
use App\Services\ELearning\LearningPlayerService;
use App\Services\ELearning\TimezoneResolverService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LearningSpaceController extends Controller
{
    public function __construct(
        private readonly LearningPlayerService $playerService,
        private readonly TimezoneResolverService $timezoneResolver
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $filters = $request->only(['status']);
        $assignments = $this->playerService->learnerAssignmentsQuery($user, $filters)
            ->paginate(12)
            ->withQueryString();

        return view('e-learning.learn.index', [
            'assignments' => $assignments,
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

    private function extractYoutubeId(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,})~', $url, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}
