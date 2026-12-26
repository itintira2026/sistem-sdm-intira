<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpananSyncLog extends Model
{
    protected $table = 'simpanan_sync_logs';

    protected $fillable = [
        'bulan',
        'tahun',
        'periode_status',
        'jumlah_karyawan',
        'total_setoran',
        'nominal_pokok_used',
        'nominal_wajib_used',
        'synced_by',
        'synced_at',
    ];

    protected $casts = [
        'bulan' => 'integer',
        'tahun' => 'integer',
        'jumlah_karyawan' => 'integer',
        'total_setoran' => 'decimal:2',
        'nominal_pokok_used' => 'decimal:2',
        'nominal_wajib_used' => 'decimal:2',
        'synced_at' => 'datetime',
    ];

    public function syncedBy()
    {
        return $this->belongsTo(User::class, 'synced_by');
    }

    public function transactions()
    {
        return $this->hasMany(SimpananTransaction::class);
    }

    public function getPeriodeAktivitasAttribute(): string
    {
        return sprintf('%04d-%02d', $this->tahun, $this->bulan);
    }
}
