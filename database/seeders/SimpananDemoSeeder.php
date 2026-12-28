<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\BranchUser;
use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\SimpananSetting;
use App\Models\SimpananTransaction;
use App\Models\SimpananWithdrawal;
use App\Models\User;
use App\Services\SimpananService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Seeder data dummy lengkap untuk seluruh fitur Data Karyawan, Simpanan Karyawan,
 * Arus Kas (termasuk transaksi <= H+3 & > H+3), Pengajuan/Approval Penarikan,
 * Pengaturan Akta & WA Admin, serta Cabang untuk test API Sync FO.
 *
 * Aman dijalankan berulang kali (idempoten).
 *
 * Cara jalankan:
 *   php artisan db:seed --class=SimpananDemoSeeder
 */
class SimpananDemoSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(SimpananService::class);

        DB::transaction(function () use ($service) {
            // 1. Pastikan role dasar ada
            foreach (['superadmin', 'hr', 'finance', 'manager', 'fo', 'marketing'] as $roleName) {
                Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            }

            // 2. Pengaturan Akta & WA Admin
            $adminUser = User::role('superadmin')->first()
                ?? User::role('finance')->first()
                ?? User::first();

            $setting = SimpananSetting::current();
            $setting->update([
                'nominal_pokok' => 15000,
                'nominal_wajib' => 2500,
                'tahan_simpanan_pokok' => true,
                'nomor_akta' => 'Akta Koperasi Karyawan No. 01/2026',
                'berlaku_mulai' => '2026-01-01',
                'wa_admin' => $setting->wa_admin ?: '081234567890',
                'nama_verifikator_finance' => $setting->nama_verifikator_finance ?: 'Siska Agustina',
                'updated_by' => $adminUser?->id,
            ]);

            // 3. Pastikan minimal 2 cabang aktif tersedia (untuk demo cabang & API FO Sync)
            $branchHO = Branch::firstOrCreate(
                ['code' => 'HO-BJM'],
                [
                    'name' => 'Head Office Banjarmasin',
                    'phone' => '0511-3300100',
                    'address' => 'Jl. Komplek Agraria I No.045, Banjarmasin Barat',
                    'is_active' => true,
                ]
            );

            $branchKalsel = Branch::firstOrCreate(
                ['code' => 'CB-BJB'],
                [
                    'name' => 'Cabang Banjarbaru',
                    'phone' => '0511-4770200',
                    'address' => 'Jl. A. Yani KM 33, Banjarbaru',
                    'is_active' => true,
                ]
            );

            // 4. Hubungkan semua User existing yang belum punya record Karyawan & Simpanan
            $wilayahPool = ['HEAD OFFICE', 'Kalimantan Selatan', 'Kalimantan Tengah', 'Kalimantan Timur', 'Riau'];
            $existingUsers = User::with('branches')->orderBy('id')->get();
            foreach ($existingUsers as $idx => $u) {
                $k = Karyawan::where('user_id', $u->id)->first();
                if (!$k) {
                    $k = Karyawan::create([
                        'user_id' => $u->id,
                        'kode_karyawan' => Karyawan::generateNextKode('KRY'),
                        'nik' => '6371042000' . str_pad((string) (100 + $u->id), 6, '0', STR_PAD_LEFT),
                        'nama' => $u->name,
                        'wilayah' => $u->branches->first()?->name ?? $wilayahPool[$idx % count($wilayahPool)],
                        'jabatan' => strtoupper($u->getRoleNames()->first() ?? 'Staff'),
                        'nama_bank' => 'BSI',
                        'no_rekening' => '7200' . str_pad((string) (100000 + $u->id), 6, '0', STR_PAD_LEFT),
                        'tanggal_masuk' => now()->subMonths(6 + ($idx * 4))->toDateString(),
                        'status' => $u->is_active ? 'AKTIF' : 'NON AKTIF',
                    ]);
                }

                $acc = SimpananAccount::firstOrCreate(['karyawan_id' => $k->id]);
                if (!$acc->transactions()->exists()) {
                    $this->seedInitialBalance($acc, 15000, 12500, 222500, now()->subMonths(2)->toDateString(), $adminUser?->id);
                    $service->recalculateAccountBalances($acc);
                }
            }

            // 5. Skenario Karyawan Dummy Lengkap untuk Demo Semua Fitur
            $demoEmployees = [
                [
                    'kode' => 'KRY9001',
                    'name' => 'Siska Agustina',
                    'username' => 'demo_siska',
                    'email' => 'siska.demo@intira.id',
                    'role' => 'fo',
                    'branch' => $branchHO,
                    'nik' => '6371025504990001',
                    'wilayah' => 'HEAD OFFICE',
                    'jabatan' => 'Staff Finance',
                    'bank' => 'BSI',
                    'rek' => '7211810127',
                    'tgl_masuk' => '2023-03-15',
                    'status' => 'AKTIF',
                    'scenario' => 'rich_with_pending_and_approved',
                ],
                [
                    'kode' => 'KRY9002',
                    'name' => 'Budi Santoso',
                    'username' => 'demo_budi',
                    'email' => 'budi.demo@intira.id',
                    'role' => 'fo',
                    'branch' => $branchKalsel,
                    'nik' => '6371031208000002',
                    'wilayah' => 'Kalimantan Selatan',
                    'jabatan' => 'Front Office',
                    'bank' => 'BSI',
                    'rek' => '7250081418',
                    'tgl_masuk' => now()->subDays(10)->toDateString(),
                    'status' => 'AKTIF',
                    'scenario' => 'new_zero_pokok', // Demo dropdown Pokok muncul & terkunci Rp 15.000
                ],
                [
                    'kode' => 'KRY9003',
                    'name' => 'Rina Marlina',
                    'username' => 'demo_rina',
                    'email' => 'rina.demo@intira.id',
                    'role' => 'fo',
                    'branch' => $branchKalsel,
                    'nik' => '6472065308020003',
                    'wilayah' => 'Kalimantan Timur',
                    'jabatan' => 'Front Office',
                    'bank' => 'BCA',
                    'rek' => '7314860823',
                    'tgl_masuk' => '2025-01-10',
                    'status' => 'AKTIF',
                    'scenario' => 'unpaid_wajib_this_month', // Demo dropdown Wajib muncul & terkunci Rp 2.500
                ],
                [
                    'kode' => 'KRY9004',
                    'name' => 'Ahmad Fauzi',
                    'username' => 'demo_ahmad',
                    'email' => 'ahmad.demo@intira.id',
                    'role' => 'fo',
                    'branch' => $branchHO,
                    'nik' => '1471012505000004',
                    'wilayah' => 'Riau',
                    'jabatan' => 'Front Office',
                    'bank' => 'BSI',
                    'rek' => '7284573328',
                    'tgl_masuk' => '2024-06-01',
                    'status' => 'AKTIF',
                    'scenario' => 'double_pending_transparency', // Demo 2 pengajuan pending & breakdown di /simpanan-saya
                ],
                [
                    'kode' => 'KRY9005',
                    'name' => 'Dewi Kartika',
                    'username' => 'demo_dewi',
                    'email' => 'dewi.demo@intira.id',
                    'role' => 'fo',
                    'branch' => $branchKalsel,
                    'nik' => '1571066306010005',
                    'wilayah' => 'Jambi',
                    'jabatan' => 'Front Office',
                    'bank' => 'Mandiri',
                    'rek' => '7278997698',
                    'tgl_masuk' => '2024-09-01',
                    'status' => 'AKTIF',
                    'scenario' => 'rejected_withdrawal',
                ],
                [
                    'kode' => 'KRY9006',
                    'name' => 'Hendra Wijaya',
                    'username' => 'demo_hendra',
                    'email' => 'hendra.demo@intira.id',
                    'role' => 'fo',
                    'branch' => $branchKalsel,
                    'nik' => '6271012605010006',
                    'wilayah' => 'Kalimantan Tengah',
                    'jabatan' => 'Front Office',
                    'bank' => 'BSI',
                    'rek' => '7264320938',
                    'tgl_masuk' => '2023-02-01',
                    'tgl_resign' => '2026-11-30',
                    'alasan_resign' => 'Pindah domisili ke luar kota',
                    'status' => 'NON AKTIF',
                    'scenario' => 'resigned_pokok_retained',
                ],
            ];

            foreach ($demoEmployees as $emp) {
                $isActive = $emp['status'] === 'AKTIF';

                $user = User::firstOrCreate(
                    ['email' => $emp['email']],
                    [
                        'name' => $emp['name'],
                        'username' => $emp['username'],
                        'phone' => '0812' . rand(10000000, 99999999),
                        'password' => bcrypt('password'),
                        'is_active' => $isActive,
                    ]
                );
                if (!$user->hasRole($emp['role'])) {
                    $user->assignRole($emp['role']);
                }

                BranchUser::firstOrCreate(
                    ['user_id' => $user->id, 'branch_id' => $emp['branch']->id],
                    ['is_manager' => false, 'is_active' => $isActive]
                );

                $karyawan = Karyawan::firstOrCreate(
                    ['kode_karyawan' => $emp['kode']],
                    [
                        'user_id' => $user->id,
                        'nik' => $emp['nik'],
                        'nama' => $emp['name'],
                        'wilayah' => $emp['wilayah'],
                        'jabatan' => $emp['jabatan'],
                        'nama_bank' => $emp['bank'],
                        'no_rekening' => $emp['rek'],
                        'tanggal_masuk' => $emp['tgl_masuk'],
                        'tanggal_resign' => $emp['tgl_resign'] ?? null,
                        'alasan_resign' => $emp['alasan_resign'] ?? null,
                        'status' => $emp['status'],
                    ]
                );

                $acc = SimpananAccount::firstOrCreate(['karyawan_id' => $karyawan->id]);

                if ($acc->transactions()->exists()) {
                    continue;
                }

                $this->applyScenario($acc, $user, $adminUser?->id, $emp['scenario'], $service);
            }

            // 6. Data Historis Eks-Karyawan (HISxxxx tanpa akun login)
            $historis = [
                [
                    'kode' => 'HIS9001',
                    'nama' => 'Abdul Azis (Historis)',
                    'rek' => '8908501780',
                    'pokok' => 15000,
                    'wajib' => 0,
                    'sukarela' => 0,
                    'penarikan' => 585000,
                ],
                [
                    'kode' => 'HIS9002',
                    'nama' => 'Nadia Putri (Historis)',
                    'rek' => '7327035066',
                    'pokok' => 15000,
                    'wajib' => 12500,
                    'sukarela' => 222500,
                    'penarikan' => 0,
                ],
            ];

            foreach ($historis as $h) {
                $k = Karyawan::firstOrCreate(
                    ['kode_karyawan' => $h['kode']],
                    [
                        'user_id' => null,
                        'nama' => $h['nama'],
                        'no_rekening' => $h['rek'],
                        'status' => 'NON AKTIF',
                    ]
                );
                $acc = SimpananAccount::firstOrCreate(['karyawan_id' => $k->id]);
                if (!$acc->transactions()->exists()) {
                    $this->seedInitialBalance(
                        $acc,
                        $h['pokok'],
                        $h['wajib'],
                        $h['sukarela'],
                        now()->subMonths(3)->toDateString(),
                        $adminUser?->id
                    );
                    if ($h['penarikan'] > 0) {
                        $acc->update(['total_penarikan' => $h['penarikan']]);
                    }
                }
            }
        });

        $this->command?->info('SimpananDemoSeeder selesai! Akun demo FO: siska.demo@intira.id / ahmad.demo@intira.id / budi.demo@intira.id (password: password)');
    }

    private function seedInitialBalance(
        SimpananAccount $acc,
        float $pokok,
        float $wajib,
        float $sukarela,
        string $tanggal,
        ?int $adminId
    ): void {
        $total = round($pokok + $wajib + $sukarela, 2);
        $date = \Carbon\Carbon::parse($tanggal);

        SimpananTransaction::create([
            'simpanan_account_id' => $acc->id,
            'type' => 'saldo_awal',
            'bulan' => (int) $date->format('n'),
            'tahun' => (int) $date->format('Y'),
            'tanggal' => $date->toDateString(),
            'amount_pokok' => $pokok,
            'amount_wajib' => $wajib,
            'amount_sukarela' => $sukarela,
            'total_amount' => $total,
            'saldo_after' => $total,
            'keterangan' => 'Saldo Awal Demo',
            'created_by' => $adminId,
        ]);

        $acc->update([
            'saldo_pokok' => $pokok,
            'saldo_wajib' => $wajib,
            'saldo_sukarela' => $sukarela,
            'total_saldo' => $total,
            'last_activity_period' => $date->format('Y-m'),
        ]);
    }

    private function applyScenario(
        SimpananAccount $acc,
        User $user,
        ?int $adminId,
        string $scenario,
        SimpananService $service
    ): void {
        $today = now()->toDateString();
        $tenDaysAgo = now()->subDays(10)->toDateString(); // > H+3 untuk demo kunci ralat HR/Finance
        $lastMonth = now()->subMonth()->startOfMonth()->addDays(14)->toDateString();

        switch ($scenario) {
            case 'rich_with_pending_and_approved':
                // Saldo awal 2 bulan lalu (> H+3)
                $this->seedInitialBalance($acc, 15000, 100000, 2385000, now()->subMonths(2)->toDateString(), $adminId);
                // Setoran bulan lalu (> H+3)
                $service->recordManualTransaction($acc, 'setoran_manual', 200000, $lastMonth, 'Setoran Bulanan Lalu', $adminId ?? $user->id);
                // Setoran hari ini (<= H+3, bisa diralat oleh HR/Finance)
                $service->recordManualTransaction($acc, 'setoran_manual', 100000, $today, 'Setoran Tambahan Sukarela', $adminId ?? $user->id);
                // 1 Penarikan sudah disetujui
                $wdApproved = $service->requestWithdrawal($acc, $user->id, 500000, $acc->karyawan->no_rekening, 'Biaya pendidikan');
                $service->approveWithdrawal($wdApproved, $adminId ?? $user->id, 'Sudah ditransfer via BSI');
                // 1 Penarikan masih pending (siap demo Download PDF, Kirim WA, Approve Drag & Drop)
                $service->requestWithdrawal($acc, $user->id, 1000000, $acc->karyawan->no_rekening, 'Renovasi rumah');
                break;

            case 'new_zero_pokok':
                // Sengaja dibiarkan 0 agar dropdown Pokok (Rp 15.000) & Wajib (Rp 2.500) muncul terkunci
                break;

            case 'unpaid_wajib_this_month':
                // Sudah penuh Pokok & bayar bulan lalu (> H+3), tapi belum bayar Wajib bulan ini
                $this->seedInitialBalance($acc, 15000, 25000, 460000, $lastMonth, $adminId);
                break;

            case 'double_pending_transparency':
                // Saldo: Pokok 15.000, Wajib 5.000, Sukarela 100.000 -> total bisa ditarik 105.000
                $this->seedInitialBalance($acc, 15000, 5000, 100000, $tenDaysAgo, $adminId);
                // 2 pengajuan pending (100.000 + 2.000 = 102.000) -> sisa bisa ditarik 3.000
                $service->requestWithdrawal($acc, $user->id, 100000, $acc->karyawan->no_rekening, 'Keperluan keluarga');
                $service->requestWithdrawal($acc, $user->id, 2000, $acc->karyawan->no_rekening, 'Keperluan tambahan');
                break;

            case 'rejected_withdrawal':
                $this->seedInitialBalance($acc, 15000, 15000, 270000, $tenDaysAgo, $adminId);
                $wdRej = $service->requestWithdrawal($acc, $user->id, 200000, $acc->karyawan->no_rekening, 'Keperluan mendesak');
                $service->rejectWithdrawal($wdRej, $adminId ?? $user->id, 'Lampiran formulir bertanda tangan belum dikirim ke WA Admin.');
                break;

            case 'resigned_pokok_retained':
                $this->seedInitialBalance($acc, 15000, 40000, 745000, now()->subMonths(2)->toDateString(), $adminId);
                // Cairkan seluruh Wajib + Sukarela (785.000), sisakan Pokok 15.000 ditahan
                $wdResign = $service->requestWithdrawal($acc, $user->id, 785000, $acc->karyawan->no_rekening, 'Pencairan resign');
                $service->approveWithdrawal($wdResign, $adminId ?? $user->id, 'Pencairan akhir masa kerja (Pokok Rp 15.000 ditahan)');
                break;
        }
    }
}
