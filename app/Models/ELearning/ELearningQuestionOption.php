<?php

namespace App\Models\ELearning;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ELearningQuestionOption extends Model
{
    protected $table = 'e_learning_question_options';

    protected $fillable = [
        'question_id',
        'option_text',
        'is_correct',
    ];

    protected $hidden = [
        'is_correct',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
    ];

    public function question(): BelongsTo
    {
        return $this->belongsTo(ELearningQuestion::class, 'question_id');
    }
}
