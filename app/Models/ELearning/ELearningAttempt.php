<?php

namespace App\Models\ELearning;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ELearningAttempt extends Model
{
    public const STATUSES = [
        'in_progress',
        'waiting_review',
        'completed',
        'passed',
        'remedial',
        'failed',
    ];

    protected $table = 'e_learning_attempts';

    protected $fillable = [
        'assignment_id',
        'assessment_id',
        'attempt_number',
        'started_at',
        'submitted_at',
        'pg_score',
        'essay_score',
        'total_score',
        'status',
        'graded_by_user_id',
        'graded_at',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'pg_score' => 'float',
        'essay_score' => 'float',
        'total_score' => 'float',
        'graded_at' => 'datetime',
    ];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ELearningAssignment::class, 'assignment_id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(ELearningAssessment::class, 'assessment_id');
    }

    public function gradedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by_user_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ELearningAttemptAnswer::class, 'attempt_id');
    }
}
