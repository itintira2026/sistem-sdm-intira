<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EssayGradingService
{
    public function __construct(private readonly LearningPlayerService $learningPlayer) {}

    /** @param array<int, array{score: int|float, note?: ?string}> $grades */
    public function grade(ELearningAttempt $attempt, array $grades, int $graderId): ELearningAttempt
    {
        return DB::transaction(function () use ($attempt, $grades, $graderId): ELearningAttempt {
            $locked = ELearningAttempt::query()
                ->with(['assessment.activeQuestions', 'answers.question'])
                ->lockForUpdate()
                ->findOrFail($attempt->id);
            $assignment = ELearningAssignment::query()->lockForUpdate()->findOrFail($locked->assignment_id);

            if ($locked->status !== 'waiting_review' || $assignment->status !== 'waiting_essay_review') {
                throw ValidationException::withMessages(['attempt' => 'Attempt ini tidak sedang menunggu penilaian.']);
            }

            $pendingAnswers = $locked->answers->filter(
                fn ($answer): bool => in_array($answer->question?->question_type, ['essay', 'file_upload'], true)
                    && $answer->earned_points === null
            );
            foreach ($pendingAnswers as $answer) {
                if (! array_key_exists($answer->id, $grades)) {
                    throw ValidationException::withMessages(['grades' => 'Nilai dan catatan untuk semua jawaban esai/file wajib dilengkapi.']);
                }

                $answer->update([
                    'earned_points' => $grades[$answer->id]['score'],
                    'grader_note' => $grades[$answer->id]['note'] ?? null,
                ]);
            }

            $allAnswers = $locked->answers()->with('question')->get();
            $nonPgAnswers = $allAnswers->filter(fn ($answer): bool => in_array($answer->question?->question_type, ['essay', 'file_upload'], true));
            if ($nonPgAnswers->contains(fn ($answer): bool => $answer->earned_points === null)) {
                throw ValidationException::withMessages(['grades' => 'Seluruh jawaban esai/file harus dinilai sebelum hasil akhir dihitung.']);
            }

            $questions = $locked->assessment->activeQuestions;
            $maxPoints = (float) $questions->sum('points');
            $pgQuestions = $questions->where('question_type', 'multiple_choice');
            $nonPgQuestions = $questions->whereIn('question_type', ['essay', 'file_upload']);
            $pgEarned = (float) $allAnswers->filter(fn ($answer): bool => $answer->question?->question_type === 'multiple_choice')->sum('earned_points');
            $nonPgEarned = (float) $nonPgAnswers->sum('earned_points');
            $maxPg = (float) $pgQuestions->sum('points');
            $maxNonPg = (float) $nonPgQuestions->sum('points');
            $pgScore = $maxPg > 0 ? round(($pgEarned / $maxPg) * 100, 2) : 0.0;
            $essayScore = $maxNonPg > 0 ? round(($nonPgEarned / $maxNonPg) * 100, 2) : 0.0;
            $finalScore = $maxPoints > 0 ? round((($pgEarned + $nonPgEarned) / $maxPoints) * 100, 2) : 0.0;

            $assessment = $locked->assessment;
            $passingGrade = (float) ($assessment->passing_grade ?? 80);
            $effectiveMaxAttempts = $assignment->effectiveMaxAttempts($assessment);
            if ($finalScore >= $passingGrade) {
                $status = 'passed';
            } elseif ($effectiveMaxAttempts > 0 && $assignment->attempt_count >= $effectiveMaxAttempts) {
                $status = 'failed';
            } else {
                $status = 'remedial';
            }

            $locked->update([
                'pg_score' => $pgScore,
                'essay_score' => $essayScore,
                'total_score' => $finalScore,
                'status' => $status,
                'graded_by_user_id' => $graderId,
                'graded_at' => now(),
            ]);
            $assignment->update([
                'pg_score' => $pgScore,
                'essay_score' => $essayScore,
                'final_score' => $finalScore,
                'status' => $status,
                'completed_at' => $status === 'passed' || $status === 'failed' ? now() : null,
                'certificate_code' => $status === 'passed'
                    ? ($assignment->certificate_code ?? $this->learningPlayer->generateUniqueCertificateCode())
                    : $assignment->certificate_code,
            ]);

            $this->learningPlayer->propagateParentCourseCompletion($assignment->fresh());

            return $locked->fresh(['assignment', 'assessment']);
        });
    }
}
