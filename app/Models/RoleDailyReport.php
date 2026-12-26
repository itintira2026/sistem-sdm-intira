<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoleDailyReport extends Model
{
    protected $fillable = [
        'user_id',
        'report_date',
        'branch_id',
        'keterangan',
        'saved_at',
        'last_edited_by',
    ];

    protected $casts = [
        'report_date' => 'date',
        'saved_at'    => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function entries()
    {
        return $this->hasMany(RoleDailyReportEntry::class);
    }

    public function attachments()
    {
        return $this->hasMany(RoleDailyReportAttachment::class);
    }

    protected static function booted(): void
    {
        // File fisik tidak ikut terhapus oleh cascade database, jadi dihapus lewat model satu per satu.
        static::deleting(function (RoleDailyReport $report) {
            $report->attachments()->get()->each->delete();
        });
    }
}
