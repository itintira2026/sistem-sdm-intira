<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReportField extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'name',
        'code',
        'input_type',
        'is_required',
        'is_active',
        'order',
        'validation_rules',
        'placeholder',
        'help_text',
        'level',
        'collect_mode',
        'formula',
        'direction',
        'score_division',
        'input_source',
        'owner_division_id',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'validation_rules' => 'array',
    ];

    // Relationship
    public function category()
    {
        return $this->belongsTo(ReportCategory::class, 'category_id');
    }

    public function details()
    {
        return $this->hasMany(DailyReportFODetail::class, 'field_id');
    }

    // Scope: hanya field aktif
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // Scope: ordered
    public function scopeOrdered($query)
    {
        return $query->orderBy('order', 'asc');
    }

    public function scopeForForm($query)
    {
        return $query->where('input_source', 'form');
    }

    // Check if field requires photo
    public function requiresPhoto()
    {
        return in_array($this->input_type, ['photo', 'photo_number']);
    }

    public function isScorable(): bool
    {
        return $this->formula !== null;
    }

    public function ownerDivision()
    {
        return $this->belongsTo(Division::class, 'owner_division_id');
    }

    public function targets()
    {
        return $this->hasMany(ReportTarget::class, 'field_id');
    }

    public function dailyEntries()
    {
        return $this->hasMany(RoleDailyReportEntry::class, 'field_id');
    }

    public function dailyAttachments()
    {
        return $this->hasMany(RoleDailyReportAttachment::class, 'field_id');
    }

    public function templateItems()
    {
        return $this->hasMany(ReportTemplateItem::class, 'field_id');
    }
}
