<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpananAccount extends Model
{
    protected $table = 'simpanan_accounts';

    protected $fillable = [
        'karyawan_id',
        'saldo_pokok',
        'saldo_wajib',
        'saldo_sukarela',
        'total_penarikan',
        'total_saldo',
        'last_activity_period',
    ];

    protected $casts = [
        'saldo_pokok' => 'decimal:2',
        'saldo_wajib' => 'decimal:2',
        'saldo_sukarela' => 'decimal:2',
        'total_penarikan' => 'decimal:2',
        'total_saldo' => 'decimal:2',
    ];

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function transactions()
    {
        return $this->hasMany(SimpananTransaction::class)->orderByDesc('tanggal')->orderByDesc('id');
    }

    public function withdrawals()
    {
        return $this->hasMany(SimpananWithdrawal::class)->orderByDesc('created_at');
    }

    public function pendingWithdrawals()
    {
        return $this->hasMany(SimpananWithdrawal::class)->where('status', 'pending');
    }

    /**
     * Accessor delegasi ke Karyawan agar view & export tetap ringkas.
     */
    public function getKodeKaryawanAttribute(): string
    {
        return $this->karyawan?->kode_karyawan ?? '-';
    }

    public function getNikAttribute(): ?string
    {
        return $this->karyawan?->nik;
    }

    public function getNamaAttribute(): string
    {
        return $this->karyawan?->nama ?? '-';
    }

    public function getWilayahAttribute(): ?string
    {
        return $this->karyawan?->wilayah;
    }

    public function getNoRekeningAttribute(): ?string
    {
        return $this->karyawan?->no_rekening;
    }

    public function getStatusAttribute(): string
    {
        return $this->karyawan?->status ?? 'NON AKTIF';
    }

    public function getUserIdAttribute(): ?int
    {
        return $this->karyawan?->user_id;
    }

    /**
     * Saldo yang bisa ditarik (Simpanan Pokok ditahan, dikurangi pengajuan pending).
     */
    public function getSaldoTersediaAttribute(): float
    {
        $pending = (float) $this->pendingWithdrawals()->sum('jumlah_diajukan');
        $withdrawable = (float) $this->saldo_wajib + (float) $this->saldo_sukarela;

        return max(0, $withdrawable - $pending);
    }

    public function getSaldoBisaDitarikKotorAttribute(): float
    {
        return (float) $this->saldo_wajib + (float) $this->saldo_sukarela;
    }

    /**
     * Rincian saldo yang sedang ditahan pengajuan pending (memotong Sukarela dulu, lalu Wajib).
     */
    public function getPendingBreakdownAttribute(): array
    {
        $totalPending = (float) $this->pendingWithdrawals()->sum('jumlah_diajukan');
        $sukarela = (float) $this->saldo_sukarela;
        $wajib = (float) $this->saldo_wajib;

        $pendingSukarela = min($totalPending, $sukarela);
        $pendingWajib = min(max(0, round($totalPending - $pendingSukarela, 2)), $wajib);

        return [
            'total_pending' => round($totalPending, 2),
            'pending_sukarela' => round($pendingSukarela, 2),
            'pending_wajib' => round($pendingWajib, 2),
            'sisa_sukarela' => max(0, round($sukarela - $pendingSukarela, 2)),
            'sisa_wajib' => max(0, round($wajib - $pendingWajib, 2)),
            'total_kotor' => round($sukarela + $wajib, 2),
            'sisa_total' => max(0, round(($sukarela + $wajib) - $totalPending, 2)),
        ];
    }
}
