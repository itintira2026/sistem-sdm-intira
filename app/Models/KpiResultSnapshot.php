<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiResultSnapshot extends Model
{
    protected $fillable = [
        'period_month',
        'role',
        'user_id',
        'user_name',
        'username',
        'branch_id',
        'branch_label',
        'am_label',
        'korwil_label',
        'fo_count',
        'total_percent',
        'payload',
        'finalized_by',
        'finalized_at',
    ];

    protected $casts = [
        'period_month'  => 'date',
        'payload'       => 'array',
        'finalized_at'  => 'datetime',
        'total_percent' => 'float',
    ];
}
