<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpananTransaction extends Model
{
    protected $table = 'simpanan_transactions';

    protected $fillable = [
        'simpanan_account_id',
        'type',
        'bulan',
        'tahun',
        'tanggal',
        'amount_pokok',
        'amount_wajib',
        'amount_sukarela',
        'total_amount',
        'saldo_after',
        'gajih_pokok_id',
        'simpanan_sync_log_id',
        'simpanan_withdrawal_id',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'bulan' => 'integer',
        'tahun' => 'integer',
        'tanggal' => 'date',
        'amount_pokok' => 'decimal:2',
        'amount_wajib' => 'decimal:2',
        'amount_sukarela' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'saldo_after' => 'decimal:2',
    ];

    public function account()
    {
        return $this->belongsTo(SimpananAccount::class, 'simpanan_account_id');
    }

    public function gajihPokok()
    {
        return $this->belongsTo(GajihPokok::class, 'gajih_pokok_id');
    }

    public function syncLog()
    {
        return $this->belongsTo(SimpananSyncLog::class, 'simpanan_sync_log_id');
    }

    public function withdrawal()
    {
        return $this->belongsTo(SimpananWithdrawal::class, 'simpanan_withdrawal_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'saldo_awal' => 'Saldo Awal',
            'setoran_payroll' => 'Setoran Payroll',
            'setoran_manual' => 'Setoran Manual',
            'penarikan' => 'Penarikan',
            'koreksi' => 'Koreksi',
            default => ucfirst((string) $this->type),
        };
    }

    /**
     * Cek apakah transaksi sudah melewati batas ralat H+3 hari.
     */
    public function isPastEditWindow(): bool
    {
        if (!$this->tanggal) {
            return false;
        }

        return $this->tanggal->copy()->startOfDay()->diffInDays(now()->startOfDay(), false) > 3;
    }

    /**
     * Cek apakah user boleh meralat/menghapus transaksi ini.
     */
    public function canBeEditedBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if (!$this->isPastEditWindow()) {
            return true;
        }

        return $user->hasRole('superadmin');
    }
}
