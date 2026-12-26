<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoleDailyReportEntry extends Model
{
    protected $fillable = [
        'role_daily_report_id',
        'field_id',
        'branch_id',
        'branch_key',
        'value_number',
        'value_boolean',
        'value_text',
    ];

    protected $casts = [
        'value_number'  => 'float',
        'value_boolean' => 'boolean',
    ];

    public function report()
    {
        return $this->belongsTo(RoleDailyReport::class, 'role_daily_report_id');
    }

    public function field()
    {
        return $this->belongsTo(ReportField::class, 'field_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    protected static function booted(): void
    {
        static::saving(function (RoleDailyReportEntry $entry) {
            $entry->branch_key = (int) ($entry->branch_id ?? 0);
        });
    }
}
