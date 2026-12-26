<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class ReportTemplateItem extends Model
{
    protected $fillable = [
        'subject_key',
        'period_month',
        'field_id',
        'is_kpi',
        'weight',
        'limit_value',
        'limit_mode',
        'limit_base_field_id',
        'rollup',
        'auto_source',
        'level',
        'collect_mode',
        'formula',
        'direction',
        'score_division',
        'activated_at',
        'activated_by',
        'created_by',
        'selection_priority',
    ];

    protected $casts = [
        'period_month' => 'date',
        'is_kpi'       => 'boolean',
        'weight'       => 'float',
        'limit_value'  => 'float',
        'activated_at' => 'datetime',
        'selection_priority' => 'integer',
    ];

    public function field()
    {
        return $this->belongsTo(ReportField::class, 'field_id');
    }

    public function isActivated(): bool
    {
        return $this->activated_at !== null;
    }

    /** Aturan efektif: override template, kalau kosong ikut master field. */
    public function effective(string $attribute)
    {
        return $this->{$attribute} ?? $this->field?->{$attribute};
    }

    public function scopeForSubject($query, string $subjectKey)
    {
        return $query->where('subject_key', $subjectKey);
    }

    public function scopeForMonth($query, Carbon $month)
    {
        return $query->where('period_month', $month->toDateString());
    }
}
