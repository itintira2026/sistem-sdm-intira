<?php

namespace App\Models\ELearning;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ELearningAssessment extends Model
{
    public const TYPES = [
        'pre_test',
        'post_test',
    ];

    protected $table = 'e_learning_assessments';

    protected $fillable = [
        'module_id',
        'type',
        'passing_grade',
        'max_attempts',
        'time_limit_minutes',
        'shuffle_questions',
        'shuffle_options',
        'is_active',
    ];

    protected $casts = [
        'passing_grade' => 'integer',
        'max_attempts' => 'integer',
        'time_limit_minutes' => 'integer',
        'shuffle_questions' => 'boolean',
        'shuffle_options' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function module(): BelongsTo
    {
        return $this->belongsTo(ELearningModule::class, 'module_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ELearningQuestion::class, 'assessment_id')->orderBy('sort_order');
    }

    public function activeQuestions(): HasMany
    {
        return $this->hasMany(ELearningQuestion::class, 'assessment_id')
            ->where('is_active', true)
            ->orderBy('sort_order');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ELearningAttempt::class, 'assessment_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
