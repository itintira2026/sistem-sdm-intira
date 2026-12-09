<?php

namespace App\Models\ELearning;

use App\Models\Division;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ELearningCourse extends Model
{
    public const STATUSES = [
        'draft',
        'published',
        'archived',
    ];

    protected $table = 'e_learning_courses';

    protected $fillable = [
        'title',
        'description',
        'start_date',
        'end_date',
        'target_role',
        'module_selection_deadline',
        'status',
        'owner_role',
        'owner_division_id',
        'created_by',
        'is_active',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'module_selection_deadline' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function ownerDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'owner_division_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function courseDivisions(): HasMany
    {
        return $this->hasMany(ELearningCourseDivision::class, 'course_id');
    }

    public function divisions(): BelongsToMany
    {
        return $this->belongsToMany(Division::class, 'e_learning_course_divisions', 'course_id', 'division_id')
            ->withPivot(['is_completed', 'completed_by_user_id', 'completed_at'])
            ->withTimestamps();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ELearningCourseItem::class, 'course_id')->orderBy('sort_order');
    }

    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(ELearningModule::class, 'e_learning_course_items', 'course_id', 'module_id')
            ->withPivot(['locked_module_version', 'division_id', 'sort_order', 'is_mandatory'])
            ->withTimestamps();
    }

    public function assignments(): MorphMany
    {
        return $this->morphMany(ELearningAssignment::class, 'assignable');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }
}
