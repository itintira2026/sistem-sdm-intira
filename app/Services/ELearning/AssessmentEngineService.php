<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AssessmentEngineService
{
    public function __construct(private readonly LearningPlayerService $learningPlayer) {}

    public function assessmentFor(ELearningAssignment $assignment, string $type, bool $allowExhaustedOrExpiredView = false): ELearningAssessment
    {
        abort_unless($assignment->assignable_type === ELearningModule::class, 404);
        abort_unless(in_array($type, ['pre_test', 'post_test'], true), 404);

        $module = $assignment->assignable;
        abort_unless($module, 404);
        $assessment = $module->assessments()->where('type', $type)->where('is_active', true)->firstOrFail();

        if ($type === 'pre_test') {
            $hasAttempt = $assessment->attempts()->where('assignment_id', $assignment->id)->exists();
            abort_unless($assignment->status === 'pre_test_pending' || $hasAttempt, 403, 'Pre-Test hanya tersedia sebelum materi dibuka.');
        } else {
            $hasQuestions = $assessment->activeQuestions()->exists();
            $canAutoComplete = ! $hasQuestions && in_array($assignment->status, ['post_test_pending', 'remedial', 'passed'], true);
            $canInspect = $allowExhaustedOrExpiredView && (
                $assignment->status === 'failed'
                || $assessment->attempts()->where('assignment_id', $assignment->id)->exists()
            );
            abort_unless($canAutoComplete || $canInspect || in_array($assignment->status, ['post_test_pending', 'remedial'], true), 403, 'Post-Test belum dapat dikerjakan.');
        }

        return $assessment;
    }

    public function start(ELearningAssignment $assignment, ELearningAssessment $assessment): ELearningAttempt
    {
        return DB::transaction(function () use ($assignment, $assessment): ELearningAttempt {
            $locked = ELearningAssignment::query()->with(['assignedBranch', 'user.branches'])->lockForUpdate()->findOrFail($assignment->id);
            $this->assertAssessmentState($locked, $assessment);

            if ($locked->is_overdue) {
                throw ValidationException::withMessages(['assessment' => 'Tenggat waktu penugasan telah berakhir. Hubungi pemberi penugasan atau HR.']);
            }

            $existing = $locked->attempts()->where('assessment_id', $assessment->id)->where('status', 'in_progress')->latest('id')->first();
            if ($existing) {
                return $existing;
            }

            $count = $locked->attempts()->where('assessment_id', $assessment->id)->count();
            if ($assessment->type === 'pre_test' && $count > 0) {
                throw ValidationException::withMessages(['assessment' => 'Pre-Test hanya dapat dikerjakan satu kali.']);
            }
            $effectiveMaxAttempts = $locked->effectiveMaxAttempts($assessment);
            if ($assessment->type === 'post_test' && $effectiveMaxAttempts > 0 && $locked->attempt_count >= $effectiveMaxAttempts) {
                throw ValidationException::withMessages(['assessment' => 'Batas percobaan Post-Test telah habis.']);
            }

            $attempt = $locked->attempts()->create([
                'assessment_id' => $assessment->id,
                'attempt_number' => $count + 1,
                'started_at' => now(),
                'status' => 'in_progress',
            ]);
            if ($assessment->type === 'post_test') {
                $locked->update(['attempt_count' => $locked->attempt_count + 1]);
            }

            return $attempt;
        });
    }

    public function completeEmptyPostTest(ELearningAssignment $assignment, ELearningAssessment $assessment, ?ELearningAttempt $attempt = null): bool
    {
        if ($assessment->type !== 'post_test'
            || ! $assessment->is_active
            || $assessment->activeQuestions()->exists()) {
            return false;
        }

        return DB::transaction(function () use ($assignment, $assessment, $attempt): bool {
            $locked = ELearningAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            abort_unless(
                $locked->assignable_type === ELearningModule::class
                    && (int) $locked->assignable_id === (int) $assessment->module_id,
                404
            );
            abort_unless(in_array($locked->status, ['post_test_pending', 'remedial', 'passed'], true), 403, 'Materi harus diselesaikan sebelum Post-Test.');

            $this->learningPlayer->passWithoutPostTest($locked);

            $inProgressAttempt = $attempt ?? ELearningAttempt::query()
                ->where('assignment_id', $locked->id)
                ->where('assessment_id', $assessment->id)
                ->where('status', 'in_progress')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($inProgressAttempt && $inProgressAttempt->status === 'in_progress') {
                $inProgressAttempt->update([
                    'submitted_at' => now(),
                    'pg_score' => null,
                    'total_score' => null,
                    'status' => 'completed',
                ]);
            }

            return true;
        });
    }

    public function saveAnswer(ELearningAttempt $attempt, ELearningQuestion $question, array $data, ?UploadedFile $file = null): ELearningAttemptAnswer
    {
        $this->assertAttemptOpen($attempt);
        abort_unless((int) $question->assessment_id === (int) $attempt->assessment_id && $question->is_active, 404);

        $answer = DB::transaction(function () use ($attempt, $question, $data, $file): ELearningAttemptAnswer {
            ELearningAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $answer = ELearningAttemptAnswer::query()
                ->where('attempt_id', $attempt->id)
                ->where('question_id', $question->id)
                ->lockForUpdate()
                ->first() ?? new ELearningAttemptAnswer(['attempt_id' => $attempt->id, 'question_id' => $question->id]);
            if ($question->question_type === 'multiple_choice') {
                $optionId = $data['selected_option_id'] ?? null;
                if ($optionId !== null) {
                    abort_unless($question->options()->whereKey($optionId)->exists(), 422);
                }
                $answer->selected_option_id = $optionId;
                $answer->essay_answer = null;
            } elseif ($question->question_type === 'essay') {
                $answer->essay_answer = $data['essay_answer'] ?? '';
                $answer->selected_option_id = null;
            } elseif ($question->question_type === 'file_upload') {
                abort_unless($file !== null || $answer->file_path !== null, 422, 'Lampiran jawaban wajib diunggah.');
            }

            if ($file) {
                $path = $file->store("e-learning/answers/{$attempt->id}", 'local');
                if ($answer->file_path && $answer->file_path !== $path) {
                    Storage::disk('local')->delete($answer->file_path);
                }
                $answer->file_path = $path;
            }
            $answer->save();

            return $answer;
        });

        return $answer;
    }

    public function submit(ELearningAssignment $assignment, ELearningAttempt $attempt): array
    {
        return DB::transaction(function () use ($assignment, $attempt): array {
            $lockedAssignment = ELearningAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $lockedAttempt = ELearningAttempt::query()->lockForUpdate()->with('assessment.activeQuestions.options')->findOrFail($attempt->id);
            abort_unless((int) $lockedAttempt->assignment_id === (int) $lockedAssignment->id, 404);
            $this->assertAttemptOpen($lockedAttempt, false);
            $assessment = $lockedAttempt->assessment;
            $this->assertAssessmentState($lockedAssignment, $assessment);

            $questions = $assessment->activeQuestions;
            if ($questions->isEmpty()) {
                if ($assessment->type !== 'post_test') {
                    throw ValidationException::withMessages(['assessment' => 'Tes belum memiliki soal aktif.']);
                }

                $lockedAttempt->update([
                    'submitted_at' => now(),
                    'pg_score' => null,
                    'total_score' => null,
                    'status' => 'completed',
                ]);
                $this->learningPlayer->passWithoutPostTest($lockedAssignment);

                return [
                    'attempt' => $lockedAttempt->fresh(),
                    'assignment' => $lockedAssignment->fresh(),
                    'pg_score' => null,
                    'waiting_review' => false,
                ];
            }
            $timeExpired = $assessment->time_limit_minutes !== null
                && now()->timestamp >= $lockedAttempt->started_at->getTimestamp() + ((int) $assessment->time_limit_minutes * 60);
            foreach ($questions as $question) {
                $answer = $lockedAttempt->answers()->where('question_id', $question->id)->first();
                if (! $answer && $timeExpired) {
                    $answer = $lockedAttempt->answers()->create(['question_id' => $question->id]);
                }
                if (! $timeExpired && (! $answer || ($question->question_type === 'multiple_choice' && ! $answer->selected_option_id)
                    || ($question->question_type === 'essay' && trim((string) $answer->essay_answer) === '')
                    || ($question->question_type === 'file_upload' && ! $answer->file_path))) {
                    throw ValidationException::withMessages(['answers' => 'Lengkapi semua jawaban sebelum mengumpulkan tes.']);
                }
            }

            $pgQuestions = $questions->where('question_type', 'multiple_choice');
            $nonPgQuestions = $questions->whereIn('question_type', ['essay', 'file_upload']);
            $earnedPg = 0.0;
            $maxPg = (float) $pgQuestions->sum('points');
            foreach ($pgQuestions as $question) {
                $answer = $lockedAttempt->answers->firstWhere('question_id', $question->id);
                $correct = $question->options->firstWhere('is_correct', true);
                $points = $correct && (int) $answer->selected_option_id === (int) $correct->id ? (float) $question->points : 0.0;
                $answer->update(['earned_points' => $points]);
                $earnedPg += $points;
            }

            $maxAll = (float) $questions->sum('points');
            $pgScore = $maxPg > 0 ? round(($earnedPg / $maxPg) * 100, 2) : null;
            $earnedTotal = $earnedPg;
            $status = 'completed';

            if ($assessment->type === 'pre_test') {
                $lockedAttempt->update(['submitted_at' => now(), 'pg_score' => $pgScore, 'total_score' => $pgScore, 'status' => 'completed']);
                $lockedAssignment->update(['pre_test_score' => $pgScore, 'status' => 'in_progress']);
                return ['attempt' => $lockedAttempt->fresh(), 'assignment' => $lockedAssignment->fresh(), 'pg_score' => $pgScore, 'waiting_review' => false];
            }

            if ($nonPgQuestions->isNotEmpty()) {
                $lockedAttempt->update(['submitted_at' => now(), 'pg_score' => $pgScore, 'total_score' => null, 'status' => 'waiting_review']);
                $lockedAssignment->update(['pg_score' => $pgScore, 'essay_score' => null, 'final_score' => null, 'status' => 'waiting_essay_review']);
                return ['attempt' => $lockedAttempt->fresh(), 'assignment' => $lockedAssignment->fresh(), 'pg_score' => $pgScore, 'waiting_review' => true];
            }

            $finalScore = $maxAll > 0 ? round(($earnedTotal / $maxAll) * 100, 2) : 0.0;
            $effectiveMaxAttempts = $lockedAssignment->effectiveMaxAttempts($assessment);
            if ($finalScore >= (float) ($assessment->passing_grade ?? 80)) {
                $status = 'passed';
                $lockedAssignment->update([
                    'pg_score' => $pgScore, 'essay_score' => null, 'final_score' => $finalScore,
                    'status' => 'passed', 'completed_at' => now(),
                    'certificate_code' => $lockedAssignment->certificate_code ?? $this->learningPlayer->generateUniqueCertificateCode(),
                ]);
            } elseif ($effectiveMaxAttempts > 0 && $lockedAssignment->attempt_count >= $effectiveMaxAttempts) {
                $status = 'failed';
                $lockedAssignment->update(['pg_score' => $pgScore, 'final_score' => $finalScore, 'status' => 'failed', 'completed_at' => now()]);
            } else {
                $status = 'remedial';
                $lockedAssignment->update(['pg_score' => $pgScore, 'final_score' => $finalScore, 'status' => 'remedial']);
            }
            $lockedAttempt->update([
                'submitted_at' => now(),
                'pg_score' => $pgScore,
                'total_score' => $finalScore,
                'status' => $status === 'remedial' ? 'failed' : $status,
            ]);
            $this->learningPlayer->propagateParentCourseCompletion($lockedAssignment->fresh());

            return ['attempt' => $lockedAttempt->fresh(), 'assignment' => $lockedAssignment->fresh(), 'pg_score' => $pgScore, 'waiting_review' => false];
        });
    }

    public function reset(ELearningAssignment $assignment, int $actorId, int $additionalAttempts = 1): ELearningAssignment
    {
        $additionalAttempts = max(1, min(10, $additionalAttempts));

        return DB::transaction(function () use ($assignment, $actorId, $additionalAttempts): ELearningAssignment {
            $locked = ELearningAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            abort_unless($locked->status === 'failed', 422, 'Hanya penugasan gagal yang dapat ditambah percobaannya.');
            $locked->update([
                'reset_count' => min(255, ((int) $locked->reset_count) + $additionalAttempts),
                'last_reset_by_user_id' => $actorId,
                'last_reset_at' => now(),
                'status' => 'remedial',
                'completed_at' => null,
            ]);
            $this->learningPlayer->propagateParentCourseCompletion($locked->fresh());

            return $locked->fresh();
        });
    }

    private function assertAssessmentState(ELearningAssignment $assignment, ELearningAssessment $assessment): void
    {
        $allowed = $assessment->type === 'pre_test'
            ? $assignment->status === 'pre_test_pending'
            : in_array($assignment->status, ['post_test_pending', 'remedial'], true);
        abort_unless($allowed, 403, 'Tes tidak tersedia untuk status penugasan ini.');
    }

    private function assertAttemptOpen(ELearningAttempt $attempt, bool $checkTime = true): void
    {
        abort_unless($attempt->status === 'in_progress' && $attempt->submitted_at === null, 403, 'Tes ini sudah dikumpulkan.');
        $assessment = $attempt->assessment;
        if ($checkTime && $assessment?->time_limit_minutes !== null) {
            $expiresAtTimestamp = $attempt->started_at->getTimestamp() + ((int) $assessment->time_limit_minutes * 60);
            if (now()->timestamp >= $expiresAtTimestamp) {
                throw ValidationException::withMessages(['time' => 'Waktu tes telah habis. Muat ulang halaman untuk mengumpulkan jawaban tersimpan.']);
            }
        }
    }
}
