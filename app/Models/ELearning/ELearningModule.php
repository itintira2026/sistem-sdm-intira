<?php

namespace App\Models\ELearning;

use App\Models\Division;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ELearningModule extends Model
{
    public const CONTENT_TYPES = [
        'youtube',
        'pdf',
        'canva',
        'zoom',
        'assessment_only',
    ];

    protected $table = 'e_learning_modules';

    protected $fillable = [
        'title',
        'slug',
        'description',
        'division_id',
        'content_type',
        'content_url',
        'file_path',
        'zoom_passcode',
        'min_duration_seconds',
        'youtube_duration_seconds',
        'is_public_library',
        'version',
        'version_label',
        'version_note',
        'owner_role',
        'owner_division_id',
        'created_by',
        'is_active',
        'last_video_error_at',
        'last_video_error_code',
    ];

    protected $casts = [
        'min_duration_seconds' => 'integer',
        'youtube_duration_seconds' => 'integer',
        'is_public_library' => 'boolean',
        'version' => 'integer',
        'is_active' => 'boolean',
        'last_video_error_at' => 'datetime',
    ];

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'division_id');
    }

    public function ownerDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'owner_division_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(ELearningAssessment::class, 'module_id');
    }

    public function preTest(): HasOne
    {
        return $this->hasOne(ELearningAssessment::class, 'module_id')->where('type', 'pre_test');
    }

    public function postTest(): HasOne
    {
        return $this->hasOne(ELearningAssessment::class, 'module_id')->where('type', 'post_test');
    }

    public function courseItems(): HasMany
    {
        return $this->hasMany(ELearningCourseItem::class, 'module_id');
    }

    public function assignments(): MorphMany
    {
        return $this->morphMany(ELearningAssignment::class, 'assignable');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopePublicLibrary(Builder $query): Builder
    {
        return $query->where('is_public_library', true);
    }

    public function getVersionLabelAttribute(?string $value): string
    {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        $major = max(1, (int) ($this->attributes['version'] ?? 1));

        return "{$major}.0.0";
    }
}
