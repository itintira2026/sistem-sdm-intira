<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Karyawan extends Model
{
    protected $table = 'karyawans';

    protected $fillable = [
        'user_id',
        'kode_karyawan',
        'nik',
        'nama',
        'wilayah',
        'jabatan',
        'nama_bank',
        'no_rekening',
        'tanggal_masuk',
        'tanggal_resign',
        'alasan_resign',
        'status',
    ];

    protected $casts = [
        'tanggal_masuk' => 'date',
        'tanggal_resign' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function simpananAccount()
    {
        return $this->hasOne(SimpananAccount::class, 'karyawan_id');
    }

    public function scopeAktif($query)
    {
        return $query->where('status', 'AKTIF');
    }

    public function scopeNonAktif($query)
    {
        return $query->where('status', 'NON AKTIF');
    }

    /**
     * Hitung masa kerja otomatis dari tanggal_masuk hingga tanggal_resign (jika resign) atau hari ini.
     */
    public function getMasaKerjaAttribute(): string
    {
        if (!$this->tanggal_masuk) {
            return '-';
        }

        $start = Carbon::parse($this->tanggal_masuk)->startOfDay();
        $end = $this->tanggal_resign
            ? Carbon::parse($this->tanggal_resign)->startOfDay()
            : now()->startOfDay();

        if ($end->lt($start)) {
            return '0 hari';
        }

        $diff = $start->diff($end);
        $parts = [];

        if ($diff->y > 0) {
            $parts[] = "{$diff->y} tahun";
        }
        if ($diff->m > 0) {
            $parts[] = "{$diff->m} bulan";
        }
        if (empty($parts)) {
            $parts[] = "{$diff->d} hari";
        }

        return implode(' ', $parts);
    }

    public function getIsResignedAttribute(): bool
    {
        return $this->tanggal_resign !== null;
    }

    public static function generateNextKode(string $prefix = 'KRY'): string
    {
        $lastCode = self::where('kode_karyawan', 'like', $prefix . '%')
            ->pluck('kode_karyawan')
            ->map(function ($code) use ($prefix) {
                $num = substr($code, strlen($prefix));
                return ctype_digit($num) ? (int) $num : 0;
            })
            ->max();

        $next = ($lastCode ?? 0) + 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
