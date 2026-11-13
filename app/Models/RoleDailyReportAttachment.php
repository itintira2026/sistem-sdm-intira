<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class RoleDailyReportAttachment extends Model
{
    protected $fillable = [
        'role_daily_report_id',
        'field_id',
        'disk',
        'file_path',
        'original_name',
        'mime',
        'size',
        'uploaded_by',
    ];

    protected $casts = ['size' => 'integer'];

    public function report()
    {
        return $this->belongsTo(RoleDailyReport::class, 'role_daily_report_id');
    }

    public function field()
    {
        return $this->belongsTo(ReportField::class, 'field_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return in_array($this->mime, ['image/jpeg', 'image/png'], true);
    }

    public function formattedSize(): string
    {
        return TaskAttachment::formatBytes($this->size);
    }

    protected static function booted(): void
    {
        static::deleting(function (RoleDailyReportAttachment $attachment) {
            $disk = $attachment->disk ?: 'local';

            if ($attachment->file_path && Storage::disk($disk)->exists($attachment->file_path)) {
                Storage::disk($disk)->delete($attachment->file_path);
            }
        });
    }
}
