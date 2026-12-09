<?php

namespace App\Models\ELearning;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ELearningAttemptAnswer extends Model
{
    protected $table = 'e_learning_attempt_answers';

    protected $fillable = [
        'attempt_id',
        'question_id',
        'selected_option_id',
        'essay_answer',
        'file_path',
        'earned_points',
        'grader_note',
    ];

    protected $casts = [
        'earned_points' => 'float',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ELearningAttempt::class, 'attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(ELearningQuestion::class, 'question_id');
    }

    public function selectedOption(): BelongsTo
    {
        return $this->belongsTo(ELearningQuestionOption::class, 'selected_option_id');
    }
}
