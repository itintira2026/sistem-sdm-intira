<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiComposition extends Model
{
    protected $fillable = ['subject_key', 'period_month', 'division', 'task_percent', 'updated_by'];

    protected $casts = ['period_month' => 'date', 'task_percent' => 'float'];
}
