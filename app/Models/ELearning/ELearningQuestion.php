<?php

namespace App\Models\ELearning;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ELearningQuestion extends Model
{
    public const TYPES = [
        'multiple_choice',
        'essay',
        'file_upload',
    ];

    protected $table = 'e_learning_questions';

    protected $fillable = [
        'assessment_id',
        'question_type',
        'question_text',
        'points',
        'grading_guide',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'points' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(ELearningAssessment::class, 'assessment_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(ELearningQuestionOption::class, 'question_id');
    }

    public function attemptAnswers(): HasMany
    {
        return $this->hasMany(ELearningAttemptAnswer::class, 'question_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
