<?php

namespace App\Models\ELearning;

use App\Models\Branch;
use App\Models\User;
use App\Services\ELearning\TimezoneResolverService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ELearningAssignment extends Model
{
    public const STATUSES = [
        'assigned',
        'pre_test_pending',
        'in_progress',
        'post_test_pending',
        'waiting_essay_review',
        'remedial',
        'passed',
        'failed',
        'excused',
    ];

    public const NON_FINAL_STATUSES = [
        'assigned',
        'pre_test_pending',
        'in_progress',
        'post_test_pending',
        'waiting_essay_review',
        'remedial',
        'failed',
    ];

    protected $table = 'e_learning_assignments';

    protected $fillable = [
        'user_id',
        'participant_name_snapshot',
        'participant_role_snapshot',
        'participant_branch_snapshot',
        'parent_assignment_id',
        'parent_assignment_key',
        'assignable_type',
        'assignable_id',
        'assignment_sequence',
        'module_version',
        'assigned_by_user_id',
        'assigned_by_name_snapshot',
        'assigned_by_role',
        'assigned_branch_id',
        'assigned_at',
        'due_date',
        'completed_at',
        'status',
        'excused_reason',
        'excused_by_user_id',
        'excused_by_name_snapshot',
        'excused_at',
        'replaced_by_assignment_id',
        'is_replacement',
        'watched_seconds',
        'max_watched_seconds',
        'material_opened_at',
        'pre_test_score',
        'pg_score',
        'best_post_test_score',
        'essay_score',
        'final_score',
        'attempt_count',
        'reset_count',
        'last_reset_by_user_id',
        'last_reset_at',
        'certificate_code',
        'last_video_error_at',
        'last_video_error_code',
    ];

    protected $casts = [
        'parent_assignment_key' => 'integer',
        'assignment_sequence' => 'integer',
        'module_version' => 'integer',
        'assigned_at' => 'datetime',
        'due_date' => 'datetime',
        'completed_at' => 'datetime',
        'watched_seconds' => 'integer',
        'max_watched_seconds' => 'integer',
        'material_opened_at' => 'datetime',
        'pre_test_score' => 'float',
        'pg_score' => 'float',
        'best_post_test_score' => 'float',
        'essay_score' => 'float',
        'final_score' => 'float',
        'attempt_count' => 'integer',
        'reset_count' => 'integer',
        'last_reset_at' => 'datetime',
        'last_video_error_at' => 'datetime',
        'excused_at' => 'datetime',
        'is_replacement' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $assignment): void {
            $assignment->parent_assignment_key = $assignment->parent_assignment_id ?? 0;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignable(): MorphTo
    {
        return $this->morphTo();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_assignment_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_assignment_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    public function assignedBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'assigned_branch_id');
    }

    public function lastResetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_reset_by_user_id');
    }

    public function excusedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'excused_by_user_id');
    }

    public function replacedByAssignment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_assignment_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ELearningAttempt::class, 'assignment_id')->orderBy('attempt_number');
    }

    public function watchLogs(): HasMany
    {
        return $this->hasMany(ELearningWatchLog::class, 'assignment_id')->orderBy('started_at');
    }

    public function getIsOverdueAttribute(): bool
    {
        if (in_array($this->status, ['passed', 'excused'], true)) {
            return false;
        }

        return app(TimezoneResolverService::class)->isOverdue($this);
    }

    public function getReplayCountAttribute(): int
    {
        $logs = $this->relationLoaded('watchLogs')
            ? $this->watchLogs->sortBy('started_at')->values()
            : $this->watchLogs()->orderBy('started_at')->get();

        $completedSessions = $logs->filter(
            fn (ELearningWatchLog $log): bool => (bool) $log->is_completed_session && $log->ended_at !== null
        )->count();

        return max(0, $completedSessions - 1);
    }

    public function scopeOverdue(Builder $query, ?Carbon $now = null): Builder
    {
        return app(TimezoneResolverService::class)->scopeOverdue(
            $query->whereNotIn($this->qualifyColumn('status'), ['passed', 'excused']),
            $now
        );
    }

    public function getExtraAttemptsAttribute(): int
    {
        return (int) $this->reset_count;
    }

    public function getModuleVersionLabelAttribute(): string
    {
        if ($this->assignable_type === ELearningModule::class && $this->assignable instanceof ELearningModule) {
            return $this->assignable->version_label;
        }

        $major = max(1, (int) ($this->attributes['module_version'] ?? 1));

        return "{$major}.0.0";
    }

    public function effectiveMaxAttempts(?ELearningAssessment $assessment): int
    {
        if (! $assessment) {
            return 0;
        }

        $base = (int) $assessment->max_attempts;
        if ($base <= 0) {
            return 0;
        }

        return $base + (int) $this->reset_count;
    }

    public function hasExhaustedAttempts(?ELearningAssessment $assessment): bool
    {
        if ($this->status === 'failed') {
            return true;
        }

        $effectiveMax = $this->effectiveMaxAttempts($assessment);
        if ($effectiveMax <= 0) {
            return false;
        }

        return (int) $this->attempt_count >= $effectiveMax;
    }
}
