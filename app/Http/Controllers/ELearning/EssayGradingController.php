<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\EssayGradingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EssayGradingController extends Controller
{
    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly EssayGradingService $grading,
    ) {}

    public function index(Request $request)
    {
        abort_unless($this->permissions->canAccessAssignmentWorkspace($request->user()), 403);

        $attempts = ELearningAttempt::query()
            ->where('status', 'waiting_review')
            ->with(['assignment.user', 'assignment.assignedBy', 'assignment.assignable', 'assessment.module'])
            ->withCount('answers')
            ->latest('submitted_at')
            ->get()
            ->filter(fn (ELearningAttempt $attempt): bool => $this->permissions->canGradeAssignment($request->user(), $attempt->assignment))
            ->values();

        return view('e-learning.grading.index', compact('attempts'));
    }

    public function show(Request $request, ELearningAttempt $attempt)
    {
        $attempt->load(['assessment.module', 'assessment.activeQuestions', 'assignment.user', 'assignment.assignedBy', 'assignment.assignable', 'answers.question']);
        abort_unless($this->permissions->canGradeAssignment($request->user(), $attempt->assignment), 403);
        abort_unless($attempt->status === 'waiting_review', 404);

        $answers = $attempt->answers
            ->filter(fn (ELearningAttemptAnswer $answer): bool => in_array($answer->question?->question_type, ['essay', 'file_upload'], true))
            ->values();

        $questions = $attempt->assessment->activeQuestions;
        $maxPoints = (float) $questions->sum('points');
        $maxPgPoints = (float) $questions->where('question_type', 'multiple_choice')->sum('points');
        $maxNonPgPoints = (float) $questions->whereIn('question_type', ['essay', 'file_upload'])->sum('points');
        $pgEarnedPoints = (float) $attempt->answers
            ->filter(fn (ELearningAttemptAnswer $answer): bool => $answer->question?->question_type === 'multiple_choice')
            ->sum('earned_points');
        $passingGrade = (float) ($attempt->assessment->passing_grade ?? 80);

        return view('e-learning.grading.show', compact(
            'attempt',
            'answers',
            'maxPoints',
            'maxPgPoints',
            'maxNonPgPoints',
            'pgEarnedPoints',
            'passingGrade'
        ));
    }

    public function grade(Request $request, ELearningAttempt $attempt)
    {
        $attempt->load(['assignment.assignable', 'assessment.activeQuestions', 'answers.question']);
        abort_unless($this->permissions->canGradeAssignment($request->user(), $attempt->assignment), 403);
        abort_unless($attempt->status === 'waiting_review', 404);

        $rules = ['grades' => ['required', 'array']];
        foreach ($attempt->answers as $answer) {
            if (! in_array($answer->question?->question_type, ['essay', 'file_upload'], true) || $answer->earned_points !== null) {
                continue;
            }
            $rules["grades.{$answer->id}.score"] = ['required', 'numeric', 'min:0', 'max:'.$answer->question->points];
            $rules["grades.{$answer->id}.note"] = ['nullable', 'string', 'max:5000'];
        }
        $validated = $request->validate($rules);
        $this->grading->grade($attempt, $validated['grades'], (int) $request->user()->id);

        return redirect()->route('e-learning-karyawan.grading.index')->with('success', 'Penilaian tersimpan. Skor akhir dan status penugasan telah diperbarui.');
    }

    public function downloadAnswerFile(Request $request, ELearningAttemptAnswer $answer)
    {
        $answer->load(['attempt.assignment.assignable', 'question']);
        abort_unless($answer->file_path && $this->permissions->canGradeAssignment($request->user(), $answer->attempt->assignment), 403);
        abort_unless(Storage::disk('local')->exists($answer->file_path), 404);

        return Storage::disk('local')->download($answer->file_path, basename($answer->file_path));
    }
}
