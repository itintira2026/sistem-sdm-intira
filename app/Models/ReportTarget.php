<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportTarget extends Model
{
    protected $fillable = [
        'period_month',
        'field_id',
        'subject_type',
        'subject_id',
        'target',
        'actual',
        'note',
        'uploaded_by',
        'uploaded_at',
    ];

    protected $casts = [
        'period_month' => 'date',
        'uploaded_at'  => 'datetime',
    ];

    public function field()
    {
        return $this->belongsTo(ReportField::class, 'field_id');
    }
}
