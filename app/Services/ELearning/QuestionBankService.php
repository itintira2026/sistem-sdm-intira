<?php

namespace App\Services\ELearning;

use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionBankService
{
    public function getOrCreateAssessment(ELearningModule $module, string $type, array $settings = []): ELearningAssessment
    {
        if (! in_array($type, ELearningAssessment::TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Tipe asesmen tidak valid.']);
        }

        $isPreTest = $type === 'pre_test';

        return ELearningAssessment::firstOrCreate(
            [
                'module_id' => $module->id,
                'type' => $type,
            ],
            [
                'passing_grade' => $isPreTest ? null : ($settings['passing_grade'] ?? 80),
                'max_attempts' => $isPreTest ? 1 : ($settings['max_attempts'] ?? 3),
                'time_limit_minutes' => $settings['time_limit_minutes'] ?? null,
                'shuffle_questions' => (bool) ($settings['shuffle_questions'] ?? true),
                'shuffle_options' => (bool) ($settings['shuffle_options'] ?? true),
                'is_active' => (bool) ($settings['is_active'] ?? true),
            ]
        );
    }

    public function updateAssessmentSettings(ELearningAssessment $assessment, array $settings): ELearningAssessment
    {
        $isPreTest = $assessment->type === 'pre_test';

        $assessment->update([
            'passing_grade' => $isPreTest ? null : (isset($settings['passing_grade']) ? (int) $settings['passing_grade'] : 80),
            'max_attempts' => $isPreTest ? 1 : max(0, (int) ($settings['max_attempts'] ?? 3)),
            'time_limit_minutes' => ! empty($settings['time_limit_minutes']) ? (int) $settings['time_limit_minutes'] : null,
            'shuffle_questions' => (bool) ($settings['shuffle_questions'] ?? false),
            'shuffle_options' => (bool) ($settings['shuffle_options'] ?? false),
            'is_active' => (bool) ($settings['is_active'] ?? true),
        ]);

        return $assessment->fresh();
    }

    /**
     * @return array{question_type: string, question_text: string, points: int, grading_guide: ?string, sort_order: int, options: array<int, array{option_text: string, is_correct: bool}>}
     */
    public function validateQuestionPayload(array $data): array
    {
        $type = (string) ($data['question_type'] ?? '');
        if (! in_array($type, ELearningQuestion::TYPES, true)) {
            throw ValidationException::withMessages(['question_type' => 'Tipe soal tidak valid.']);
        }

        $text = trim((string) ($data['question_text'] ?? ''));
        if ($text === '') {
            throw ValidationException::withMessages(['question_text' => 'Teks pertanyaan wajib diisi.']);
        }

        $points = (int) ($data['points'] ?? 10);
        if ($points < 1) {
            throw ValidationException::withMessages(['points' => 'Poin soal minimal 1.']);
        }

        $gradingGuide = isset($data['grading_guide']) && trim((string) $data['grading_guide']) !== ''
            ? trim((string) $data['grading_guide'])
            : null;

        $normalizedOptions = [];
        if ($type === 'multiple_choice') {
            $rawOptions = $data['options'] ?? [];
            $correctIndex = $data['correct_option'] ?? null;

            foreach ($rawOptions as $idx => $opt) {
                if (is_array($opt)) {
                    $optText = trim((string) ($opt['option_text'] ?? ''));
                    $isCorrect = $correctIndex !== null
                        ? ((string) $correctIndex === (string) $idx)
                        : (bool) ($opt['is_correct'] ?? false);
                } else {
                    $optText = trim((string) $opt);
                    $isCorrect = $correctIndex !== null && (string) $correctIndex === (string) $idx;
                }

                if ($optText !== '') {
                    $normalizedOptions[] = [
                        'option_text' => $optText,
                        'is_correct' => $isCorrect,
                    ];
                }
            }

            if (count($normalizedOptions) < 2) {
                throw ValidationException::withMessages([
                    'options' => 'Soal pilihan ganda harus memiliki minimal 2 pilihan jawaban.',
                ]);
            }

            $correctCount = collect($normalizedOptions)->where('is_correct', true)->count();
            if ($correctCount !== 1) {
                throw ValidationException::withMessages([
                    'options' => 'Soal pilihan ganda wajib memiliki tepat 1 jawaban benar.',
                ]);
            }
        }

        return [
            'question_type' => $type,
            'question_text' => $text,
            'points' => $points,
            'grading_guide' => $type === 'multiple_choice' ? null : $gradingGuide,
            'sort_order' => max(1, (int) ($data['sort_order'] ?? 1)),
            'options' => $normalizedOptions,
        ];
    }

    public function createQuestion(ELearningAssessment $assessment, array $data): ELearningQuestion
    {
        $validated = $this->validateQuestionPayload($data);

        return DB::transaction(function () use ($assessment, $validated): ELearningQuestion {
            $nextSort = $validated['sort_order'] > 1
                ? $validated['sort_order']
                : ((int) $assessment->questions()->max('sort_order') + 1);

            $question = ELearningQuestion::create([
                'assessment_id' => $assessment->id,
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'points' => $validated['points'],
                'grading_guide' => $validated['grading_guide'],
                'sort_order' => $nextSort,
                'is_active' => true,
            ]);

            foreach ($validated['options'] as $opt) {
                ELearningQuestionOption::create([
                    'question_id' => $question->id,
                    'option_text' => $opt['option_text'],
                    'is_correct' => $opt['is_correct'],
                ]);
            }

            return $question->load('options');
        });
    }

    /**
     * Clone-on-Edit ONLY when the question already has e_learning_attempt_answers.
     * Editing an unanswered question is always in-place, even if its module has assignments.
     *
     * @return array{question: ELearningQuestion, cloned: bool}
     */
    public function updateQuestion(ELearningQuestion $question, array $data): array
    {
        $validated = $this->validateQuestionPayload($data);

        return DB::transaction(function () use ($question, $validated): array {
            /** @var ELearningQuestion $locked */
            $locked = ELearningQuestion::query()->whereKey($question->id)->lockForUpdate()->firstOrFail();

            $hasAttemptAnswers = $locked->attemptAnswers()->exists();

            if (! $hasAttemptAnswers) {
                $locked->update([
                    'question_type' => $validated['question_type'],
                    'question_text' => $validated['question_text'],
                    'points' => $validated['points'],
                    'grading_guide' => $validated['grading_guide'],
                    'sort_order' => $validated['sort_order'] ?: $locked->sort_order,
                ]);

                $locked->options()->delete();
                foreach ($validated['options'] as $opt) {
                    ELearningQuestionOption::create([
                        'question_id' => $locked->id,
                        'option_text' => $opt['option_text'],
                        'is_correct' => $opt['is_correct'],
                    ]);
                }

                return [
                    'question' => $locked->fresh('options'),
                    'cloned' => false,
                ];
            }

            // Question already has historical answers -> deactivate old & clone inside same assessment
            $locked->update(['is_active' => false]);

            $cloned = ELearningQuestion::create([
                'assessment_id' => $locked->assessment_id,
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'points' => $validated['points'],
                'grading_guide' => $validated['grading_guide'],
                'sort_order' => $validated['sort_order'] ?: $locked->sort_order,
                'is_active' => true,
            ]);

            foreach ($validated['options'] as $opt) {
                ELearningQuestionOption::create([
                    'question_id' => $cloned->id,
                    'option_text' => $opt['option_text'],
                    'is_correct' => $opt['is_correct'],
                ]);
            }

            return [
                'question' => $cloned->load('options'),
                'cloned' => true,
            ];
        });
    }

    public function deactivateQuestion(ELearningQuestion $question): void
    {
        $question->update(['is_active' => false]);
    }
}
