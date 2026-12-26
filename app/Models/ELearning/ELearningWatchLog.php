<?php

namespace App\Models\ELearning;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ELearningWatchLog extends Model
{
    protected $table = 'e_learning_watch_logs';

    protected $fillable = [
        'assignment_id',
        'started_at',
        'ended_at',
        'duration_seconds',
        'is_completed_session',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'duration_seconds' => 'integer',
        'is_completed_session' => 'boolean',
    ];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ELearningAssignment::class, 'assignment_id');
    }
}
