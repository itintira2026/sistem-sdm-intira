<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpananSetting extends Model
{
    protected $table = 'simpanan_settings';

    protected $fillable = [
        'nominal_pokok',
        'nominal_wajib',
        'tahan_simpanan_pokok',
        'nomor_akta',
        'berlaku_mulai',
        'wa_admin',
        'nama_verifikator_finance',
        'updated_by',
    ];

    protected $casts = [
        'nominal_pokok' => 'decimal:2',
        'nominal_wajib' => 'decimal:2',
        'tahan_simpanan_pokok' => 'boolean',
        'berlaku_mulai' => 'date',
    ];

    /**
     * Format nomor WA ke format internasional (62xxx) untuk link wa.me.
     */
    public function getWaAdminFormattedAttribute(): ?string
    {
        if (empty($this->wa_admin)) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $this->wa_admin);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        return self::query()->latest('id')->first() ?? self::create([
            'nominal_pokok' => 15000,
            'nominal_wajib' => 2500,
            'tahan_simpanan_pokok' => true,
            'nomor_akta' => 'Default Awal',
        ]);
    }
}
