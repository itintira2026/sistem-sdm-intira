<?php

namespace App\Models\ELearning;

use App\Models\Division;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ELearningCourseItem extends Model
{
    protected $table = 'e_learning_course_items';

    protected $fillable = [
        'course_id',
        'module_id',
        'locked_module_version',
        'division_id',
        'sort_order',
        'is_mandatory',
    ];

    protected $casts = [
        'locked_module_version' => 'integer',
        'sort_order' => 'integer',
        'is_mandatory' => 'boolean',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(ELearningCourse::class, 'course_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(ELearningModule::class, 'module_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'division_id');
    }
}
