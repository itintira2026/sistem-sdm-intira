<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'task_delegation_id',
        'input_by',
        'attachment_policy',
        'default_weight',
        'title',
        'description',
        'tracking_mode',
        'numeric_scoring',
        'unit',
        'unit_type',
        'has_weight',
        'repeat_mode',
        'period_start',
        'period_end',
        'reference_task_id',
        'created_by',
        'division_scope',
        'status',
    ];

    protected $casts = [
        'has_weight' => 'boolean',
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function division()
    {
        return $this->belongsTo(Division::class, 'division_scope');
    }

    public function referenceTask()
    {
        return $this->belongsTo(Task::class, 'reference_task_id');
    }

    public function assignees()
    {
        return $this->hasMany(TaskAssignee::class);
    }

    public function attachments()
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeFrozen($query)
    {
        return $query->where('status', 'frozen');
    }

    public function isSelfRecord(): bool
    {
        return ! $this->has_weight;
    }

    public function formatValue(float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $n = (float) $value;

        return match ($this->unit_type) {
            'currency' => 'Rp ' . number_format($n, 0, ',', '.'),
            'percent'  => rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',') . '%',
            default    => number_format($n, fmod($n, 1) == 0 ? 0 : 2, ',', '.')
                . ($this->unit ? ' ' . $this->unit : ''),
        };
    }

    public function usesProportionalScoring(): bool
    {
        return $this->tracking_mode === 'numeric' && ($this->repeat_mode === 'cumulative' || $this->numeric_scoring === 'proportional');
    }

    public function scoringLabel(): string
    {
        return match ($this->tracking_mode) {
            'checklist' => 'Diterima / tidak diterima (0 atau 100%)',
            'text' => 'Teks · diterima / tidak diterima (0 atau 100%)',
            default => $this->usesProportionalScoring()
                ? 'Proporsional · capaian ÷ target, maksimal 100%'
                : 'Tercapai / tidak tercapai · 0 atau 100%',
        };
    }
}
