<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningQuestion;
use App\Services\ELearning\AssessmentEngineService;
use App\Services\ELearning\ELearningPermissionService;
use Illuminate\Http\Request;

class AssessmentEngineController extends Controller
{
    public function __construct(
        private readonly AssessmentEngineService $engine,
        private readonly ELearningPermissionService $permissions,
        private readonly \App\Services\ELearning\TimezoneResolverService $timezoneResolver,
    ) {}

    public function intro(Request $request, ELearningAssignment $assignment, string $type)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);
        $assessment = $this->engine->assessmentFor($assignment, $type, true);
        if ($this->engine->completeEmptyPostTest($assignment, $assessment)) {
            return redirect()->route('e-learning-karyawan.learn.module', $assignment);
        }
        $questions = $assessment->activeQuestions()->get(['id', 'question_type', 'points']);
        $latest = $assignment->attempts()->where('assessment_id', $assessment->id)->latest('attempt_number')->first();

        return view('e-learning.assessments.intro', [
            'assignment' => $assignment->load(['assignable', 'assignedBranch', 'assignedBy']),
            'assessment' => $assessment,
            'type' => $type,
            'questions' => $questions,
            'latestAttempt' => $latest,
            'timezoneResolver' => $this->timezoneResolver,
        ]);
    }

    public function start(Request $request, ELearningAssignment $assignment, string $type)
    {
        abort_unless((int) $assignment->user_id === (int) $request->user()->id, 403);
        if ($type === 'pre_test') {
            abort_unless($assignment->status === 'pre_test_pending', 403, 'Pre-Test sudah selesai.');
        }
        $assessment = $this->engine->assessmentFor($assignment, $type);
        if ($this->engine->completeEmptyPostTest($assignment, $assessment)) {
            return redirect()->route('e-learning-karyawan.learn.module', $assignment);
        }
        $attempt = $this->engine->start($assignment, $assessment);

        return redirect()->route('e-learning-karyawan.assessments.attempt', $attempt);
    }

    public function attempt(Request $request, ELearningAttempt $attempt)
    {
        $this->authorizeLearner($request, $attempt);
        abort_unless($attempt->status === 'in_progress', 403);
        $assessment = $attempt->assessment;
        if ($this->engine->completeEmptyPostTest($attempt->assignment, $assessment, $attempt)) {
            return redirect()->route('e-learning-karyawan.learn.module', $attempt->assignment);
        }
        $questions = $assessment->activeQuestions()->with('options:id,question_id,option_text')->get();
        if ($assessment->shuffle_questions) {
            $questions = $questions->shuffle()->values();
        }
        $questions = $questions->map(function (ELearningQuestion $question) use ($assessment): array {
            $options = $question->question_type === 'multiple_choice'
                ? $question->options->map(fn ($option) => ['id' => $option->id, 'option_text' => $option->option_text])
                : collect();
            if ($assessment->shuffle_options) {
                $options = $options->shuffle()->values();
            }

            return [
                'id' => $question->id,
                'question_type' => $question->question_type,
                'question_text' => $question->question_text,
                'points' => $question->points,
                'options' => $options,
            ];
        });
        $answers = $attempt->answers()->get()->keyBy('question_id');
        $expiresAtTimestamp = $assessment->time_limit_minutes !== null
            ? $attempt->started_at->getTimestamp() + ((int) $assessment->time_limit_minutes * 60)
            : null;
        $remainingSeconds = $expiresAtTimestamp !== null
            ? max(0, $expiresAtTimestamp - now()->timestamp)
            : null;

        return view('e-learning.assessments.attempt', compact('attempt', 'assessment', 'questions', 'answers', 'remainingSeconds', 'expiresAtTimestamp'));
    }

    public function save(Request $request, ELearningAttempt $attempt, ELearningQuestion $question)
    {
        $this->authorizeLearner($request, $attempt);
        abort_unless((int) $question->assessment_id === (int) $attempt->assessment_id, 404);
        $rules = match ($question->question_type) {
            'multiple_choice' => [
                'question_id' => ['required', 'integer', 'in:'.$question->id],
                'selected_option_id' => ['required', 'integer', 'exists:e_learning_question_options,id'],
            ],
            'essay' => [
                'question_id' => ['required', 'integer', 'in:'.$question->id],
                'essay_answer' => ['required', 'string', 'max:20000'],
            ],
            'file_upload' => [
                'question_id' => ['required', 'integer', 'in:'.$question->id],
                'file' => ['required', 'file', 'max:5120', 'mimes:pdf,xlsx,xls,docx,jpg,jpeg,png'],
            ],
            default => abort(422),
        };
        $validated = $request->validate($rules);
        if (isset($validated['selected_option_id'])) {
            abort_unless($question->options()->whereKey($validated['selected_option_id'])->exists(), 422);
        }

        $answer = $this->engine->saveAnswer($attempt, $question, $validated, $request->file('file'));

        return response()->json(['saved' => true, 'question_id' => $question->id, 'saved_at' => $answer->updated_at?->toIso8601String()]);
    }

    public function submit(Request $request, ELearningAttempt $attempt)
    {
        $this->authorizeLearner($request, $attempt);
        $result = $this->engine->submit($attempt->assignment, $attempt);

        return redirect()->route('e-learning-karyawan.assessments.result', $result['attempt'])
            ->with('assessment_result', $result);
    }

    public function result(Request $request, ELearningAttempt $attempt)
    {
        $this->authorizeLearner($request, $attempt);

        $attempt->load(['assessment.module', 'assignment.parent.children.assignable', 'assignment.assignedBy']);
        $nextEventModule = null;
        $assignment = $attempt->assignment;

        if ($assignment && $assignment->status === 'passed' && $assignment->parent) {
            $nextEventModule = $assignment->parent->children
                ->first(fn (ELearningAssignment $sibling): bool => (int) $sibling->id !== (int) $assignment->id
                    && $sibling->assignable_type === \App\Models\ELearning\ELearningModule::class
                    && $sibling->status !== 'passed');
        }

        return view('e-learning.assessments.result', [
            'attempt' => $attempt,
            'result' => session('assessment_result'),
            'nextEventModule' => $nextEventModule,
        ]);
    }

    public function resetAttempt(Request $request, ELearningAssignment $assignment)
    {
        abort_unless($this->permissions->canResetAttempt($request->user(), $assignment), 403);
        $validated = $request->validate([
            'additional_attempts' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);
        $additional = (int) ($validated['additional_attempts'] ?? 1);
        $this->engine->reset($assignment, (int) $request->user()->id, $additional);

        return back()->with('success', "Berhasil menambahkan +{$additional} percobaan (+ Tambah Percobaan). Riwayat attempt tetap tersimpan.");
    }

    public function bulkResetAttempts(Request $request)
    {
        $viewer = $request->user();
        abort_unless($this->permissions->canViewMonitoring($viewer), 403);

        $validated = $request->validate([
            'assignment_ids' => ['required', 'array', 'min:1'],
            'assignment_ids.*' => ['integer', 'exists:e_learning_assignments,id'],
            'additional_attempts' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);
        $additional = (int) ($validated['additional_attempts'] ?? 1);

        $assignments = ELearningAssignment::query()
            ->whereIn('id', $validated['assignment_ids'])
            ->with(['assignable', 'parent.assignable'])
            ->get();

        foreach ($assignments as $assignment) {
            abort_unless($this->permissions->canResetAttempt($viewer, $assignment), 403);
        }

        $count = 0;
        foreach ($assignments as $assignment) {
            $this->engine->reset($assignment, (int) $viewer->id, $additional);
            $count++;
        }

        return back()->with('success', "Berhasil menambahkan +{$additional} percobaan (+ Tambah Percobaan) untuk {$count} penugasan.");
    }

    private function authorizeLearner(Request $request, ELearningAttempt $attempt): void
    {
        abort_unless((int) $attempt->assignment()->value('user_id') === (int) $request->user()->id, 403);
    }
}
