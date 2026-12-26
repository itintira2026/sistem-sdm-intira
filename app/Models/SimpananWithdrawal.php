<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpananWithdrawal extends Model
{
    protected $table = 'simpanan_withdrawals';

    protected $fillable = [
        'simpanan_account_id',
        'user_id',
        'kode_pengajuan',
        'jumlah_diajukan',
        'potong_sukarela',
        'potong_wajib',
        'no_rekening_tujuan',
        'alasan',
        'status',
        'catatan_admin',
        'bukti_transfer',
        'dokumen_instruksi',
        'dokumen_ttd',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'jumlah_diajukan' => 'decimal:2',
        'potong_sukarela' => 'decimal:2',
        'potong_wajib' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public function account()
    {
        return $this->belongsTo(SimpananAccount::class, 'simpanan_account_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public static function generateKode(): string
    {
        $prefix = 'WD-' . now()->format('Ym') . '-';
        $count = self::where('kode_pengajuan', 'like', $prefix . '%')->count() + 1;

        do {
            $kode = $prefix . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $count++;
        } while (self::where('kode_pengajuan', $kode)->exists());

        return $kode;
    }

    /**
     * Hitung rincian saldo sebelum, estimasi potongan, dan saldo sesudah untuk dokumen PDF & WA.
     */
    public function buildBreakdown(): array
    {
        $account = $this->account;
        $jumlah = (float) $this->jumlah_diajukan;

        if ($this->status === 'approved') {
            $potongSukarela = (float) $this->potong_sukarela;
            $potongWajib = (float) $this->potong_wajib;
            $sukarelaSesudah = (float) $account->saldo_sukarela;
            $wajibSesudah = (float) $account->saldo_wajib;
            $sukarelaSebelum = round($sukarelaSesudah + $potongSukarela, 2);
            $wajibSebelum = round($wajibSesudah + $potongWajib, 2);
            $penarikanSebelumnya = max(0, round((float) $account->total_penarikan - $jumlah, 2));
        } else {
            $sukarelaSebelum = (float) $account->saldo_sukarela;
            $wajibSebelum = (float) $account->saldo_wajib;
            $potongSukarela = min($jumlah, $sukarelaSebelum);
            $potongWajib = max(0, round($jumlah - $potongSukarela, 2));
            $sukarelaSesudah = max(0, round($sukarelaSebelum - $potongSukarela, 2));
            $wajibSesudah = max(0, round($wajibSebelum - $potongWajib, 2));
            $penarikanSebelumnya = (float) $account->total_penarikan;
        }

        return [
            'wajib_sebelum' => $wajibSebelum,
            'sukarela_sebelum' => $sukarelaSebelum,
            'total_sebelum' => round($wajibSebelum + $sukarelaSebelum, 2),
            'potong_wajib' => $potongWajib,
            'potong_sukarela' => $potongSukarela,
            'jumlah_diajukan' => $jumlah,
            'wajib_sesudah' => $wajibSesudah,
            'sukarela_sesudah' => $sukarelaSesudah,
            'total_sesudah' => round($wajibSesudah + $sukarelaSesudah, 2),
            'penarikan_sebelumnya' => $penarikanSebelumnya,
        ];
    }

    /**
     * Buat URL WhatsApp (wa.me) untuk mengirim draft pengajuan ke Admin.
     */
    public function buildWhatsappUrl(?SimpananSetting $setting = null): ?string
    {
        $setting = $setting ?? SimpananSetting::current();
        $phone = $setting->wa_admin_formatted;

        if (!$phone) {
            return null;
        }

        $karyawan = $this->account?->karyawan;
        $data = $this->buildBreakdown();

        $lines = [
            "Halo Admin/Finance, saya mengajukan *Penarikan Simpanan Karyawan* dengan rincian:",
            '',
            "• No. Pengajuan: *{$this->kode_pengajuan}*",
            '• Tanggal: ' . $this->created_at->format('d/m/Y'),
            '• ID Karyawan: ' . ($karyawan?->kode_karyawan ?? '-'),
            '• Nama: *' . ($karyawan?->nama ?? '-') . '*',
            '• Wilayah: ' . ($karyawan?->wilayah ?: '-'),
            '• No. Rekening: ' . ($this->no_rekening_tujuan ?: ($karyawan?->no_rekening ?: '-')),
            '• Nominal Diajukan: *Rp ' . number_format($data['jumlah_diajukan'], 0, ',', '.') . '*',
            '  - Simpanan Sukarela: Rp ' . number_format($data['potong_sukarela'], 0, ',', '.'),
            '  - Simpanan Wajib: Rp ' . number_format($data['potong_wajib'], 0, ',', '.'),
            '• Keperluan: ' . ($this->alasan ?: '-'),
            '',
            'Terlampir dokumen PDF Draft Pengajuan Penarikan untuk diverifikasi dan di-approve. Terima kasih.',
        ];

        return 'https://wa.me/' . $phone . '?text=' . rawurlencode(implode("\n", $lines));
    }
}
