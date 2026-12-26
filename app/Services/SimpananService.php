<?php

namespace App\Services;

use App\Models\GajihPokok;
use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\SimpananSetting;
use App\Models\SimpananSyncLog;
use App\Models\SimpananTransaction;
use App\Models\SimpananWithdrawal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SimpananService
{
    /**
     * Ringkasan saldo (sesuai sheet RINGKASAN), mendukung filter status, wilayah, dan search.
     */
    public function getSummary(?string $status = null, ?string $wilayah = null, ?string $search = null): array
    {
        $latestSync = SimpananSyncLog::query()->latest('id')->first();

        $query = SimpananAccount::query()
            ->join('karyawans', 'karyawans.id', '=', 'simpanan_accounts.karyawan_id');

        if ($status) {
            $query->where('karyawans.status', $status);
        }

        if ($wilayah) {
            $query->where('karyawans.wilayah', $wilayah);
        }

        if ($search) {
            $s = trim($search);
            $query->where(function ($q) use ($s) {
                $q->where('karyawans.nama', 'like', "%{$s}%")
                    ->orWhere('karyawans.kode_karyawan', 'like', "%{$s}%")
                    ->orWhere('karyawans.nik', 'like', "%{$s}%")
                    ->orWhere('karyawans.no_rekening', 'like', "%{$s}%");
            });
        }

        $totals = $query
            ->selectRaw('COALESCE(SUM(simpanan_accounts.total_saldo), 0) as total_saldo')
            ->selectRaw('COALESCE(SUM(simpanan_accounts.saldo_pokok), 0) as simpanan_pokok')
            ->selectRaw('COALESCE(SUM(simpanan_accounts.saldo_wajib), 0) as simpanan_wajib')
            ->selectRaw('COALESCE(SUM(simpanan_accounts.saldo_sukarela), 0) as simpanan_sukarela')
            ->selectRaw('COALESCE(SUM(simpanan_accounts.total_penarikan), 0) as total_penarikan')
            ->selectRaw("COALESCE(SUM(CASE WHEN karyawans.status = 'AKTIF' THEN 1 ELSE 0 END), 0) as karyawan_aktif")
            ->selectRaw("COALESCE(SUM(CASE WHEN karyawans.status = 'NON AKTIF' THEN 1 ELSE 0 END), 0) as karyawan_non_aktif")
            ->first();

        $pendingQuery = SimpananWithdrawal::where('status', 'pending');
        if ($status || $wilayah || $search) {
            $pendingQuery->whereHas('account.karyawan', function ($qk) use ($status, $wilayah, $search) {
                if ($status) {
                    $qk->where('status', $status);
                }
                if ($wilayah) {
                    $qk->where('wilayah', $wilayah);
                }
                if ($search) {
                    $s = trim($search);
                    $qk->where(function ($q) use ($s) {
                        $q->where('nama', 'like', "%{$s}%")
                            ->orWhere('kode_karyawan', 'like', "%{$s}%")
                            ->orWhere('nik', 'like', "%{$s}%")
                            ->orWhere('no_rekening', 'like', "%{$s}%");
                    });
                }
            });
        }

        $aktivitasAcuan = $latestSync
            ? $latestSync->periode_aktivitas
            : (SimpananAccount::whereNotNull('last_activity_period')->max('last_activity_period') ?? now()->subMonth()->format('Y-m'));

        $periodeStatus = $latestSync
            ? $latestSync->periode_status
            : now()->format('Y-m');

        return [
            'periode_status' => $periodeStatus,
            'aktivitas_acuan' => $aktivitasAcuan,
            'total_saldo' => (float) ($totals->total_saldo ?? 0),
            'simpanan_pokok' => (float) ($totals->simpanan_pokok ?? 0),
            'simpanan_wajib' => (float) ($totals->simpanan_wajib ?? 0),
            'simpanan_sukarela' => (float) ($totals->simpanan_sukarela ?? 0),
            'total_penarikan' => (float) ($totals->total_penarikan ?? 0),
            'karyawan_aktif' => (int) ($totals->karyawan_aktif ?? 0),
            'karyawan_non_aktif' => (int) ($totals->karyawan_non_aktif ?? 0),
            'pending_withdrawals' => $pendingQuery->count(),
        ];
    }

    /**
     * Hitung pemecahan setoran:
     * - Pokok: hingga mencapai target akta (sekali)
     * - Wajib: hingga mencapai target akta per bulan (sekali per bulan)
     * - Sukarela: sisanya
     */
    public function calculateAllocation(
        float $setoran,
        float $currentPokok,
        SimpananSetting $setting,
        float $wajibPaidThisMonth = 0.0
    ): array {
        $setoran = max(0, $setoran);
        $targetPokok = (float) $setting->nominal_pokok;
        $targetWajib = (float) $setting->nominal_wajib;

        $kekuranganPokok = max(0, $targetPokok - $currentPokok);
        $masukPokok = min($setoran, $kekuranganPokok);

        $sisa = $setoran - $masukPokok;
        $kekuranganWajib = max(0, $targetWajib - $wajibPaidThisMonth);
        $masukWajib = min($sisa, $kekuranganWajib);

        $masukSukarela = max(0, $sisa - $masukWajib);

        return [
            'pokok' => round($masukPokok, 2),
            'wajib' => round($masukWajib, 2),
            'sukarela' => round($masukSukarela, 2),
        ];
    }

    /**
     * Total Simpanan Wajib yang sudah masuk pada (bulan, tahun) tertentu untuk akun ini.
     */
    public function getWajibPaidForMonth(int $accountId, int $bulan, int $tahun): float
    {
        return (float) SimpananTransaction::where('simpanan_account_id', $accountId)
            ->where('bulan', $bulan)
            ->where('tahun', $tahun)
            ->where('amount_wajib', '>', 0)
            ->sum('amount_wajib');
    }

    /**
     * Preview data payroll yang belum di-sync pada periode (bulan, tahun).
     */
    public function previewSyncFromPayroll(int $bulan, int $tahun): array
    {
        $setting = SimpananSetting::current();

        $syncedGajihIds = SimpananTransaction::whereNotNull('gajih_pokok_id')
            ->pluck('gajih_pokok_id')
            ->flip();

        $gajihRows = GajihPokok::query()
            ->where('bulan', $bulan)
            ->where('tahun', $tahun)
            ->where('simpanan', '>', 0)
            ->orderBy('id')
            ->get();

        $userIds = $gajihRows->pluck('user_id')->unique()->values();
        $users = User::with('branches')->whereIn('id', $userIds)->get()->keyBy('id');

        $karyawansByUser = Karyawan::with('simpananAccount')->whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $karyawansByName = Karyawan::with('simpananAccount')->whereNull('user_id')->get()->keyBy(function ($k) {
            return mb_strtoupper(trim($k->nama));
        });

        $items = [];
        $alreadySyncedCount = 0;
        $totalSetoran = 0;
        $totalPokok = 0;
        $totalWajib = 0;
        $totalSukarela = 0;

        foreach ($gajihRows as $gp) {
            if ($syncedGajihIds->has($gp->id)) {
                $alreadySyncedCount++;
                continue;
            }

            $user = $users->get($gp->user_id);
            if (!$user) {
                continue;
            }

            $karyawan = $karyawansByUser->get($user->id)
                ?? $karyawansByName->get(mb_strtoupper(trim($user->name)));

            $account = $karyawan?->simpananAccount;

            $currentPokok = $account ? (float) $account->saldo_pokok : 0.0;
            $wajibPaid = $account ? $this->getWajibPaidForMonth($account->id, $bulan, $tahun) : 0.0;
            $setoran = (float) $gp->simpanan;
            $alloc = $this->calculateAllocation($setoran, $currentPokok, $setting, $wajibPaid);

            $totalSetoran += $setoran;
            $totalPokok += $alloc['pokok'];
            $totalWajib += $alloc['wajib'];
            $totalSukarela += $alloc['sukarela'];

            $items[] = [
                'gajih_pokok_id' => $gp->id,
                'user_id' => $user->id,
                'nama' => $karyawan?->nama ?? $user->name,
                'wilayah' => $karyawan?->wilayah ?? ($user->branches->first()?->name ?? '-'),
                'kode_karyawan' => $karyawan?->kode_karyawan ?? 'BARU (Auto KRY)',
                'is_new_account' => $account === null,
                'setoran' => $setoran,
                'pokok' => $alloc['pokok'],
                'wajib' => $alloc['wajib'],
                'sukarela' => $alloc['sukarela'],
            ];
        }

        return [
            'setting' => $setting,
            'items' => $items,
            'already_synced_count' => $alreadySyncedCount,
            'total_karyawan' => count($items),
            'total_setoran' => $totalSetoran,
            'total_pokok' => $totalPokok,
            'total_wajib' => $totalWajib,
            'total_sukarela' => $totalSukarela,
        ];
    }

    /**
     * Eksekusi Sync dari Payroll per periode dalam 1 transaksi database.
     */
    public function executeSyncFromPayroll(
        int $bulan,
        int $tahun,
        ?string $periodeStatus,
        bool $updateStatus,
        int $adminUserId
    ): SimpananSyncLog {
        $periodeAktivitas = sprintf('%04d-%02d', $tahun, $bulan);
        if (empty($periodeStatus)) {
            $periodeStatus = Carbon::createFromDate($tahun, $bulan, 1)->addMonth()->format('Y-m');
        }

        return DB::transaction(function () use ($bulan, $tahun, $periodeAktivitas, $periodeStatus, $updateStatus, $adminUserId) {
            $setting = SimpananSetting::current();

            $syncedGajihIds = SimpananTransaction::whereNotNull('gajih_pokok_id')
                ->pluck('gajih_pokok_id')
                ->flip();

            $gajihRows = GajihPokok::query()
                ->where('bulan', $bulan)
                ->where('tahun', $tahun)
                ->where('simpanan', '>', 0)
                ->orderBy('id')
                ->get();

            $unsynced = $gajihRows->filter(fn ($gp) => !$syncedGajihIds->has($gp->id));

            if ($unsynced->isEmpty()) {
                throw ValidationException::withMessages([
                    'bulan' => "Tidak ada data potongan simpanan baru yang perlu di-sync untuk periode {$periodeAktivitas}.",
                ]);
            }

            $syncLog = SimpananSyncLog::create([
                'bulan' => $bulan,
                'tahun' => $tahun,
                'periode_status' => $periodeStatus,
                'jumlah_karyawan' => 0,
                'total_setoran' => 0,
                'nominal_pokok_used' => $setting->nominal_pokok,
                'nominal_wajib_used' => $setting->nominal_wajib,
                'synced_by' => $adminUserId,
                'synced_at' => now(),
            ]);

            $userIds = $unsynced->pluck('user_id')->unique()->values();
            $users = User::with('branches')->whereIn('id', $userIds)->get()->keyBy('id');

            $count = 0;
            $totalSetoran = 0.0;
            $tanggalTransaksi = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->toDateString();

            foreach ($unsynced as $gp) {
                $user = $users->get($gp->user_id);
                if (!$user) {
                    continue;
                }

                // 1. Cari atau buat data master Karyawan
                $karyawan = Karyawan::where('user_id', $user->id)->lockForUpdate()->first();

                if (!$karyawan) {
                    $karyawan = Karyawan::whereNull('user_id')
                        ->whereRaw('UPPER(TRIM(nama)) = ?', [mb_strtoupper(trim($user->name))])
                        ->lockForUpdate()
                        ->first();

                    if ($karyawan) {
                        $karyawan->user_id = $user->id;
                        $karyawan->save();
                    }
                }

                if (!$karyawan) {
                    $karyawan = Karyawan::create([
                        'user_id' => $user->id,
                        'kode_karyawan' => Karyawan::generateNextKode('KRY'),
                        'nama' => $user->name,
                        'wilayah' => $user->branches->first()?->name,
                        'status' => 'AKTIF',
                    ]);
                }

                // 2. Cari atau buat rekening SimpananAccount
                $account = SimpananAccount::where('karyawan_id', $karyawan->id)->lockForUpdate()->first();
                if (!$account) {
                    $account = SimpananAccount::create([
                        'karyawan_id' => $karyawan->id,
                        'saldo_pokok' => 0,
                        'saldo_wajib' => 0,
                        'saldo_sukarela' => 0,
                        'total_penarikan' => 0,
                        'total_saldo' => 0,
                    ]);
                }

                $setoran = (float) $gp->simpanan;
                $wajibPaid = $this->getWajibPaidForMonth($account->id, $bulan, $tahun);
                $alloc = $this->calculateAllocation($setoran, (float) $account->saldo_pokok, $setting, $wajibPaid);

                $account->saldo_pokok = round((float) $account->saldo_pokok + $alloc['pokok'], 2);
                $account->saldo_wajib = round((float) $account->saldo_wajib + $alloc['wajib'], 2);
                $account->saldo_sukarela = round((float) $account->saldo_sukarela + $alloc['sukarela'], 2);
                $account->total_saldo = round(
                    (float) $account->saldo_pokok + (float) $account->saldo_wajib + (float) $account->saldo_sukarela,
                    2
                );
                $account->last_activity_period = $periodeAktivitas;
                $account->save();

                if ($updateStatus && $karyawan->status !== 'AKTIF') {
                    $karyawan->update(['status' => 'AKTIF']);
                }

                SimpananTransaction::create([
                    'simpanan_account_id' => $account->id,
                    'type' => 'setoran_payroll',
                    'bulan' => $bulan,
                    'tahun' => $tahun,
                    'tanggal' => $tanggalTransaksi,
                    'amount_pokok' => $alloc['pokok'],
                    'amount_wajib' => $alloc['wajib'],
                    'amount_sukarela' => $alloc['sukarela'],
                    'total_amount' => $setoran,
                    'saldo_after' => $account->total_saldo,
                    'gajih_pokok_id' => $gp->id,
                    'simpanan_sync_log_id' => $syncLog->id,
                    'keterangan' => "Sync Payroll {$periodeAktivitas}",
                    'created_by' => $adminUserId,
                ]);

                $count++;
                $totalSetoran += $setoran;
            }

            if ($updateStatus) {
                $activeAccountIds = SimpananTransaction::where('type', 'setoran_payroll')
                    ->where('bulan', $bulan)
                    ->where('tahun', $tahun)
                    ->pluck('simpanan_account_id')
                    ->unique();

                if ($activeAccountIds->isNotEmpty()) {
                    $activeKaryawanIds = SimpananAccount::whereIn('id', $activeAccountIds)
                        ->pluck('karyawan_id')
                        ->unique();

                    Karyawan::whereIn('id', $activeKaryawanIds)->update(['status' => 'AKTIF']);
                    Karyawan::whereNotIn('id', $activeKaryawanIds)->update(['status' => 'NON AKTIF']);
                }
            }

            $syncLog->update([
                'jumlah_karyawan' => $count,
                'total_setoran' => round($totalSetoran, 2),
            ]);

            return $syncLog;
        });
    }

    /**
     * Karyawan mengajukan penarikan simpanan (Simpanan Pokok ditahan).
     */
    public function requestWithdrawal(
        SimpananAccount $account,
        ?int $userId,
        float $jumlah,
        ?string $noRekeningTujuan,
        ?string $alasan
    ): SimpananWithdrawal {
        return DB::transaction(function () use ($account, $userId, $jumlah, $noRekeningTujuan, $alasan) {
            $locked = SimpananAccount::with('karyawan')->where('id', $account->id)->lockForUpdate()->firstOrFail();

            $pending = (float) SimpananWithdrawal::where('simpanan_account_id', $locked->id)
                ->where('status', 'pending')
                ->sum('jumlah_diajukan');

            $saldoTersedia = max(0, ((float) $locked->saldo_wajib + (float) $locked->saldo_sukarela) - $pending);

            if ($jumlah <= 0) {
                throw ValidationException::withMessages([
                    'jumlah_diajukan' => 'Nominal penarikan harus lebih dari 0.',
                ]);
            }

            if ($jumlah > $saldoTersedia) {
                throw ValidationException::withMessages([
                    'jumlah_diajukan' => 'Nominal melebihi saldo yang bisa ditarik (Rp ' . number_format($saldoTersedia, 0, ',', '.') . '). Simpanan Pokok ditahan.',
                ]);
            }

            return SimpananWithdrawal::create([
                'simpanan_account_id' => $locked->id,
                'user_id' => $userId,
                'kode_pengajuan' => SimpananWithdrawal::generateKode(),
                'jumlah_diajukan' => round($jumlah, 2),
                'no_rekening_tujuan' => $noRekeningTujuan ?: $locked->karyawan?->no_rekening,
                'alasan' => $alasan,
                'status' => 'pending',
            ]);
        });
    }

    /**
     * Admin/HR/Finance menyetujui penarikan: potong Sukarela dulu, lalu Wajib. Pokok tetap ditahan.
     */
    public function approveWithdrawal(
        SimpananWithdrawal $withdrawal,
        int $adminUserId,
        ?string $catatanAdmin = null,
        ?string $buktiTransferPath = null,
        ?string $dokumenInstruksiPath = null,
        ?string $dokumenTtdPath = null
    ): SimpananWithdrawal {
        return DB::transaction(function () use ($withdrawal, $adminUserId, $catatanAdmin, $buktiTransferPath, $dokumenInstruksiPath, $dokumenTtdPath) {
            $lockedWd = SimpananWithdrawal::where('id', $withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($lockedWd->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan penarikan ini sudah diproses sebelumnya.',
                ]);
            }

            $account = SimpananAccount::where('id', $lockedWd->simpanan_account_id)->lockForUpdate()->firstOrFail();
            $jumlah = (float) $lockedWd->jumlah_diajukan;
            $withdrawable = (float) $account->saldo_wajib + (float) $account->saldo_sukarela;

            if ($jumlah > $withdrawable) {
                throw ValidationException::withMessages([
                    'jumlah_diajukan' => 'Saldo Wajib + Sukarela karyawan saat ini (Rp ' . number_format($withdrawable, 0, ',', '.') . ') tidak mencukupi. Simpanan Pokok tetap ditahan.',
                ]);
            }

            $potongSukarela = min($jumlah, (float) $account->saldo_sukarela);
            $potongWajib = round($jumlah - $potongSukarela, 2);

            $account->saldo_sukarela = round((float) $account->saldo_sukarela - $potongSukarela, 2);
            $account->saldo_wajib = round((float) $account->saldo_wajib - $potongWajib, 2);
            $account->total_penarikan = round((float) $account->total_penarikan + $jumlah, 2);
            $account->total_saldo = round(
                (float) $account->saldo_pokok + (float) $account->saldo_wajib + (float) $account->saldo_sukarela,
                2
            );
            $account->save();

            $lockedWd->update([
                'potong_sukarela' => $potongSukarela,
                'potong_wajib' => $potongWajib,
                'status' => 'approved',
                'catatan_admin' => $catatanAdmin,
                'bukti_transfer' => $buktiTransferPath ?? $lockedWd->bukti_transfer,
                'dokumen_instruksi' => $dokumenInstruksiPath ?? $lockedWd->dokumen_instruksi,
                'dokumen_ttd' => $dokumenTtdPath ?? $lockedWd->dokumen_ttd,
                'approved_by' => $adminUserId,
                'approved_at' => now(),
            ]);

            SimpananTransaction::create([
                'simpanan_account_id' => $account->id,
                'type' => 'penarikan',
                'bulan' => (int) now()->format('n'),
                'tahun' => (int) now()->format('Y'),
                'tanggal' => now()->toDateString(),
                'amount_pokok' => 0,
                'amount_wajib' => -$potongWajib,
                'amount_sukarela' => -$potongSukarela,
                'total_amount' => -$jumlah,
                'saldo_after' => $account->total_saldo,
                'simpanan_withdrawal_id' => $lockedWd->id,
                'keterangan' => "Penarikan disetujui ({$lockedWd->kode_pengajuan})" . ($catatanAdmin ? " - {$catatanAdmin}" : ''),
                'created_by' => $adminUserId,
            ]);

            return $lockedWd;
        });
    }

    /**
     * Admin/HR/Finance menolak pengajuan penarikan.
     */
    public function rejectWithdrawal(
        SimpananWithdrawal $withdrawal,
        int $adminUserId,
        string $catatanAdmin
    ): SimpananWithdrawal {
        return DB::transaction(function () use ($withdrawal, $adminUserId, $catatanAdmin) {
            $lockedWd = SimpananWithdrawal::where('id', $withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($lockedWd->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan penarikan ini sudah diproses sebelumnya.',
                ]);
            }

            $lockedWd->update([
                'status' => 'rejected',
                'catatan_admin' => $catatanAdmin,
                'approved_by' => $adminUserId,
                'approved_at' => now(),
            ]);

            return $lockedWd;
        });
    }

    /**
     * Pencatatan manual oleh Admin/HR/Finance (setoran manual atau penarikan langsung).
     */
    public function recordManualTransaction(
        SimpananAccount $account,
        string $type,
        float $jumlah,
        string $tanggal,
        ?string $keterangan,
        int $adminUserId
    ): SimpananTransaction {
        return DB::transaction(function () use ($account, $type, $jumlah, $tanggal, $keterangan, $adminUserId) {
            $locked = SimpananAccount::where('id', $account->id)->lockForUpdate()->firstOrFail();
            $date = Carbon::parse($tanggal);

            if ($type === 'penarikan') {
                $withdrawable = (float) $locked->saldo_wajib + (float) $locked->saldo_sukarela;
                if ($jumlah <= 0 || $jumlah > $withdrawable) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Nominal penarikan harus > 0 dan tidak melebihi saldo Wajib + Sukarela (Rp ' . number_format($withdrawable, 0, ',', '.') . '). Simpanan Pokok ditahan.',
                    ]);
                }

                $potongSukarela = min($jumlah, (float) $locked->saldo_sukarela);
                $potongWajib = round($jumlah - $potongSukarela, 2);

                $locked->saldo_sukarela = round((float) $locked->saldo_sukarela - $potongSukarela, 2);
                $locked->saldo_wajib = round((float) $locked->saldo_wajib - $potongWajib, 2);
                $locked->total_penarikan = round((float) $locked->total_penarikan + $jumlah, 2);
                $locked->total_saldo = round(
                    (float) $locked->saldo_pokok + (float) $locked->saldo_wajib + (float) $locked->saldo_sukarela,
                    2
                );
                $locked->save();

                return SimpananTransaction::create([
                    'simpanan_account_id' => $locked->id,
                    'type' => 'penarikan',
                    'bulan' => (int) $date->format('n'),
                    'tahun' => (int) $date->format('Y'),
                    'tanggal' => $date->toDateString(),
                    'amount_pokok' => 0,
                    'amount_wajib' => -$potongWajib,
                    'amount_sukarela' => -$potongSukarela,
                    'total_amount' => -$jumlah,
                    'saldo_after' => $locked->total_saldo,
                    'keterangan' => $keterangan ?: 'Penarikan langsung oleh Admin',
                    'created_by' => $adminUserId,
                ]);
            }

            // setoran_manual
            if ($jumlah <= 0) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Nominal setoran harus lebih dari 0.',
                ]);
            }

            $setting = SimpananSetting::current();
            $bulan = (int) $date->format('n');
            $tahun = (int) $date->format('Y');
            $wajibPaid = $this->getWajibPaidForMonth($locked->id, $bulan, $tahun);
            $alloc = $this->calculateAllocation($jumlah, (float) $locked->saldo_pokok, $setting, $wajibPaid);

            $locked->saldo_pokok = round((float) $locked->saldo_pokok + $alloc['pokok'], 2);
            $locked->saldo_wajib = round((float) $locked->saldo_wajib + $alloc['wajib'], 2);
            $locked->saldo_sukarela = round((float) $locked->saldo_sukarela + $alloc['sukarela'], 2);
            $locked->total_saldo = round(
                (float) $locked->saldo_pokok + (float) $locked->saldo_wajib + (float) $locked->saldo_sukarela,
                2
            );
            $locked->save();

            return SimpananTransaction::create([
                'simpanan_account_id' => $locked->id,
                'type' => 'setoran_manual',
                'bulan' => $bulan,
                'tahun' => $tahun,
                'tanggal' => $date->toDateString(),
                'amount_pokok' => $alloc['pokok'],
                'amount_wajib' => $alloc['wajib'],
                'amount_sukarela' => $alloc['sukarela'],
                'total_amount' => $jumlah,
                'saldo_after' => $locked->total_saldo,
                'keterangan' => $keterangan ?: 'Setoran manual oleh Admin',
                'created_by' => $adminUserId,
            ]);
        });
    }

    /**
     * Setoran manual terarah ke satu jenis simpanan tertentu (pokok / wajib / sukarela) dengan validasi ketat.
     */
    public function recordTargetedManualDeposit(
        SimpananAccount $account,
        string $target,
        float $jumlah,
        string $tanggal,
        ?string $keterangan,
        int $adminUserId
    ): SimpananTransaction {
        if ($jumlah <= 0) {
            throw ValidationException::withMessages([
                'jumlah' => 'Nominal setoran harus lebih dari 0.',
            ]);
        }

        return DB::transaction(function () use ($account, $target, $jumlah, $tanggal, $keterangan, $adminUserId) {
            $locked = SimpananAccount::where('id', $account->id)->lockForUpdate()->firstOrFail();
            $setting = SimpananSetting::current();
            $date = Carbon::parse($tanggal);
            $bulan = (int) $date->format('n');
            $tahun = (int) $date->format('Y');

            $pokok = 0.0;
            $wajib = 0.0;
            $sukarela = 0.0;

            if ($target === 'pokok') {
                $sisaPokok = max(0, round((float) $setting->nominal_pokok - (float) $locked->saldo_pokok, 2));
                if ($sisaPokok <= 0) {
                    throw ValidationException::withMessages([
                        'target_simpanan' => 'Simpanan Pokok karyawan ini sudah terpenuhi (Rp ' . number_format((float) $setting->nominal_pokok, 0, ',', '.') . ').',
                    ]);
                }
                if (round($jumlah, 2) !== $sisaPokok) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Nominal Simpanan Pokok sudah ditetapkan sesuai akta sebesar Rp ' . number_format($sisaPokok, 0, ',', '.') . ' dan tidak dapat diubah.',
                    ]);
                }
                $pokok = $sisaPokok;
            } elseif ($target === 'wajib') {
                $wajibPaid = $this->getWajibPaidForMonth($locked->id, $bulan, $tahun);
                $sisaWajib = max(0, round((float) $setting->nominal_wajib - $wajibPaid, 2));
                if ($sisaWajib <= 0) {
                    throw ValidationException::withMessages([
                        'target_simpanan' => 'Simpanan Wajib bulan ' . sprintf('%04d-%02d', $tahun, $bulan) . ' sudah terpenuhi.',
                    ]);
                }
                if (round($jumlah, 2) !== $sisaWajib) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Nominal Simpanan Wajib sudah ditetapkan sesuai akta sebesar Rp ' . number_format($sisaWajib, 0, ',', '.') . ' dan tidak dapat diubah.',
                    ]);
                }
                $wajib = $sisaWajib;
            } else {
                $sukarela = round($jumlah, 2);
            }

            $locked->saldo_pokok = round((float) $locked->saldo_pokok + $pokok, 2);
            $locked->saldo_wajib = round((float) $locked->saldo_wajib + $wajib, 2);
            $locked->saldo_sukarela = round((float) $locked->saldo_sukarela + $sukarela, 2);
            $locked->total_saldo = round(
                (float) $locked->saldo_pokok + (float) $locked->saldo_wajib + (float) $locked->saldo_sukarela,
                2
            );
            $locked->save();

            $defaultKet = match ($target) {
                'pokok' => 'Setoran Simpanan Pokok',
                'wajib' => 'Setoran Simpanan Wajib ' . sprintf('%04d-%02d', $tahun, $bulan),
                default => 'Setoran Simpanan Sukarela',
            };

            return SimpananTransaction::create([
                'simpanan_account_id' => $locked->id,
                'type' => 'setoran_manual',
                'bulan' => $bulan,
                'tahun' => $tahun,
                'tanggal' => $date->toDateString(),
                'amount_pokok' => $pokok,
                'amount_wajib' => $wajib,
                'amount_sukarela' => $sukarela,
                'total_amount' => round($jumlah, 2),
                'saldo_after' => $locked->total_saldo,
                'keterangan' => $keterangan ?: $defaultKet,
                'created_by' => $adminUserId,
            ]);
        });
    }

    /**
     * Setoran massal sekaligus untuk seluruh karyawan AKTIF (opsional filter wilayah).
     */
    public function recordBulkDeposit(
        float $jumlah,
        string $tanggal,
        ?string $wilayah,
        bool $skipAlreadyDeposited,
        ?string $keterangan,
        int $adminUserId
    ): array {
        if ($jumlah <= 0) {
            throw ValidationException::withMessages([
                'jumlah' => 'Nominal setoran harus lebih dari 0.',
            ]);
        }

        $date = Carbon::parse($tanggal);
        $bulan = (int) $date->format('n');
        $tahun = (int) $date->format('Y');
        $periode = sprintf('%04d-%02d', $tahun, $bulan);

        return DB::transaction(function () use ($jumlah, $date, $bulan, $tahun, $periode, $wilayah, $skipAlreadyDeposited, $keterangan, $adminUserId) {
            $setting = SimpananSetting::current();

            $query = SimpananAccount::query()
                ->join('karyawans', 'karyawans.id', '=', 'simpanan_accounts.karyawan_id')
                ->where('karyawans.status', 'AKTIF')
                ->select('simpanan_accounts.*');

            if ($wilayah) {
                $query->where('karyawans.wilayah', $wilayah);
            }

            $accounts = $query->lockForUpdate()->get();

            if ($accounts->isEmpty()) {
                throw ValidationException::withMessages([
                    'wilayah' => 'Tidak ada rekening karyawan AKTIF yang sesuai filter.',
                ]);
            }

            $processed = 0;
            $skipped = 0;
            $totalAmount = 0.0;

            foreach ($accounts as $account) {
                if ($skipAlreadyDeposited) {
                    $existsThisMonth = SimpananTransaction::where('simpanan_account_id', $account->id)
                        ->where('bulan', $bulan)
                        ->where('tahun', $tahun)
                        ->whereIn('type', ['setoran_manual', 'setoran_payroll'])
                        ->exists();

                    if ($existsThisMonth) {
                        $skipped++;
                        continue;
                    }
                }

                $wajibPaid = $this->getWajibPaidForMonth($account->id, $bulan, $tahun);
                $alloc = $this->calculateAllocation($jumlah, (float) $account->saldo_pokok, $setting, $wajibPaid);

                $account->saldo_pokok = round((float) $account->saldo_pokok + $alloc['pokok'], 2);
                $account->saldo_wajib = round((float) $account->saldo_wajib + $alloc['wajib'], 2);
                $account->saldo_sukarela = round((float) $account->saldo_sukarela + $alloc['sukarela'], 2);
                $account->total_saldo = round(
                    (float) $account->saldo_pokok + (float) $account->saldo_wajib + (float) $account->saldo_sukarela,
                    2
                );
                $account->last_activity_period = $periode;
                $account->save();

                SimpananTransaction::create([
                    'simpanan_account_id' => $account->id,
                    'type' => 'setoran_manual',
                    'bulan' => $bulan,
                    'tahun' => $tahun,
                    'tanggal' => $date->toDateString(),
                    'amount_pokok' => $alloc['pokok'],
                    'amount_wajib' => $alloc['wajib'],
                    'amount_sukarela' => $alloc['sukarela'],
                    'total_amount' => $jumlah,
                    'saldo_after' => $account->total_saldo,
                    'keterangan' => $keterangan ?: "Setoran Massal {$periode}",
                    'created_by' => $adminUserId,
                ]);

                $processed++;
                $totalAmount += $jumlah;
            }

            return [
                'processed' => $processed,
                'skipped' => $skipped,
                'total_amount' => round($totalAmount, 2),
            ];
        });
    }

    /**
     * Ralat (edit) transaksi simpanan lalu hitung ulang seluruh saldo akun & saldo_after secara kronologis.
     */
    public function updateTransaction(
        SimpananTransaction $transaction,
        string $tanggal,
        float $amountPokok,
        float $amountWajib,
        float $amountSukarela,
        ?string $keterangan
    ): SimpananTransaction {
        return DB::transaction(function () use ($transaction, $tanggal, $amountPokok, $amountWajib, $amountSukarela, $keterangan) {
            $lockedTrx = SimpananTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();
            $account = SimpananAccount::where('id', $lockedTrx->simpanan_account_id)->lockForUpdate()->firstOrFail();

            $date = Carbon::parse($tanggal);

            // Untuk penarikan, pastikan nilainya negatif (uang keluar)
            if ($lockedTrx->type === 'penarikan') {
                $amountPokok = -abs($amountPokok);
                $amountWajib = -abs($amountWajib);
                $amountSukarela = -abs($amountSukarela);
            }

            $total = round($amountPokok + $amountWajib + $amountSukarela, 2);

            $lockedTrx->update([
                'tanggal' => $date->toDateString(),
                'bulan' => (int) $date->format('n'),
                'tahun' => (int) $date->format('Y'),
                'amount_pokok' => round($amountPokok, 2),
                'amount_wajib' => round($amountWajib, 2),
                'amount_sukarela' => round($amountSukarela, 2),
                'total_amount' => $total,
                'keterangan' => $keterangan,
            ]);

            $this->recalculateAccountBalances($account);

            return $lockedTrx->fresh();
        });
    }

    /**
     * Hapus transaksi simpanan (ralat batal) lalu hitung ulang seluruh saldo akun.
     */
    public function deleteTransaction(SimpananTransaction $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            $lockedTrx = SimpananTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();
            $account = SimpananAccount::where('id', $lockedTrx->simpanan_account_id)->lockForUpdate()->firstOrFail();

            $lockedTrx->delete();

            $this->recalculateAccountBalances($account);
        });
    }

    /**
     * Hitung ulang saldo_after setiap mutasi dan saldo akhir rekening dari buku besar transaksi.
     */
    public function recalculateAccountBalances(SimpananAccount $account): SimpananAccount
    {
        $transactions = SimpananTransaction::where('simpanan_account_id', $account->id)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $pokok = 0.0;
        $wajib = 0.0;
        $sukarela = 0.0;
        $totalPenarikan = 0.0;

        foreach ($transactions as $trx) {
            $pokok = round($pokok + (float) $trx->amount_pokok, 2);
            $wajib = round($wajib + (float) $trx->amount_wajib, 2);
            $sukarela = round($sukarela + (float) $trx->amount_sukarela, 2);

            if ($trx->type === 'penarikan' || (float) $trx->total_amount < 0) {
                $totalPenarikan = round($totalPenarikan + abs((float) $trx->total_amount), 2);
            }

            $runningSaldo = round($pokok + $wajib + $sukarela, 2);
            if ((float) $trx->saldo_after !== $runningSaldo) {
                $trx->saldo_after = $runningSaldo;
                $trx->save();
            }
        }

        $account->update([
            'saldo_pokok' => $pokok,
            'saldo_wajib' => $wajib,
            'saldo_sukarela' => $sukarela,
            'total_penarikan' => $totalPenarikan,
            'total_saldo' => round($pokok + $wajib + $sukarela, 2),
        ]);

        return $account;
    }
}
