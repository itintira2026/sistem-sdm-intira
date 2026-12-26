<?php

use App\Models\GajihPokok;
use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\SimpananSetting;
use App\Models\User;
use App\Services\SimpananService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class);

beforeEach(function () {
    $migrations = [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2026_01_12_042648_create_permission_tables.php',
        'database/migrations/2026_01_13_080301_create_branches_table.php',
        'database/migrations/2026_01_14_021413_create_branch_users_table.php',
        'database/migrations/2026_01_14_034325_create_gajih_pokoks_table.php',
        'database/migrations/2026_12_22_100000_create_karyawans_table.php',
        'database/migrations/2026_12_22_100001_create_simpanan_settings_table.php',
        'database/migrations/2026_12_22_100002_create_simpanan_accounts_table.php',
        'database/migrations/2026_12_22_100003_create_simpanan_sync_logs_table.php',
        'database/migrations/2026_12_22_100004_create_simpanan_withdrawals_table.php',
        'database/migrations/2026_12_22_100005_create_simpanan_transactions_table.php',
        'database/migrations/2026_12_23_100001_add_wa_admin_to_simpanan_settings_table.php',
        'database/migrations/2026_12_23_100002_add_documents_to_simpanan_withdrawals_table.php',
    ];

    foreach ($migrations as $path) {
        Artisan::call('migrate', ['--path' => $path]);
    }

    foreach (['superadmin', 'hr', 'finance', 'fo', 'manager'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }
});

test('masa kerja dihitung otomatis dan berhenti saat tanggal resign tercatat', function () {
    $karyawan = Karyawan::create([
        'kode_karyawan' => 'KRY0001',
        'nama' => 'Andi Wijaya',
        'tanggal_masuk' => '2024-01-01',
        'tanggal_resign' => '2025-07-01',
        'status' => 'NON AKTIF',
    ]);

    expect($karyawan->masa_kerja)->toBe('1 tahun 6 bulan');
    expect($karyawan->is_resigned)->toBeTrue();
});

test('resign mengubah status karyawan menjadi NON AKTIF dan menonaktifkan akun user', function () {
    $hr = User::factory()->create(['is_active' => true, 'username' => 'hr_resign']);
    $hr->assignRole('hr');

    $emp = User::factory()->create(['is_active' => true, 'name' => 'Rina Resign', 'username' => 'rina_resign', 'is_active' => true]);
    $emp->assignRole('fo');

    $karyawan = Karyawan::create([
        'user_id' => $emp->id,
        'kode_karyawan' => 'KRY0002',
        'nama' => 'Rina Resign',
        'tanggal_masuk' => '2024-01-10',
        'status' => 'AKTIF',
    ]);

    $this->actingAs($hr)
        ->post(route('karyawan.resign', $karyawan), [
            'tanggal_resign' => '2026-06-10',
            'alasan_resign' => 'Pindah kota',
            'nonaktifkan_user' => 1,
        ])
        ->assertRedirect(route('karyawan.index'));

    $karyawan->refresh();
    $emp->refresh();

    expect($karyawan->status)->toBe('NON AKTIF');
    expect($karyawan->tanggal_resign->format('Y-m-d'))->toBe('2026-06-10');
    expect($karyawan->masa_kerja)->toBe('2 tahun 5 bulan');
    expect($emp->is_active)->toBeFalse();
});

test('alokasi setoran mengikuti aturan pokok, wajib, sukarela dan penyesuaian akta baru', function () {
    $service = app(SimpananService::class);
    $setting = SimpananSetting::current();

    $m1 = $service->calculateAllocation(50000, 0, $setting);
    expect($m1)->toBe(['pokok' => 15000.0, 'wajib' => 2500.0, 'sukarela' => 32500.0]);

    $m2 = $service->calculateAllocation(50000, 15000, $setting);
    expect($m2)->toBe(['pokok' => 0.0, 'wajib' => 2500.0, 'sukarela' => 47500.0]);

    $newSetting = SimpananSetting::create([
        'nominal_pokok' => 25000,
        'nominal_wajib' => 5000,
        'tahan_simpanan_pokok' => true,
        'nomor_akta' => 'Akta 2027',
    ]);
    $m3 = $service->calculateAllocation(50000, 15000, $newSetting);
    expect($m3)->toBe(['pokok' => 10000.0, 'wajib' => 5000.0, 'sukarela' => 35000.0]);
});

test('sync dari payroll membuat karyawan & rekening simpanan, mencegah double sync', function () {
    $admin = User::factory()->create(['is_active' => true, 'username' => 'admin_sync']);
    $admin->assignRole('finance');

    $emp = User::factory()->create(['is_active' => true, 'name' => 'Budi Santoso', 'username' => 'budi_sync']);
    $emp->assignRole('fo');

    GajihPokok::create([
        'user_id' => $emp->id,
        'golongan' => 'A',
        'amount' => 3000000,
        'tunjangan_makan' => 0,
        'tunjangan_transportasi' => 0,
        'tunjangan_jabatan' => 0,
        'tunjangan_komunikasi' => 0,
        'ptg_bpjs_ketenagakerjaan' => 0,
        'ptg_bpjs_kesehatan' => 0,
        'total_revenue' => 0,
        'persentase_revenue' => 0,
        'bonus_revenue' => 0,
        'total_kpi' => 0,
        'persentase_kpi' => 0,
        'bonus_kpi' => 0,
        'simpanan' => 50000,
        'bulan' => 11,
        'tahun' => 2026,
        'hari_kerja' => 25,
    ]);

    $service = app(SimpananService::class);
    $log = $service->executeSyncFromPayroll(11, 2026, '2026-12', true, $admin->id);

    expect($log->jumlah_karyawan)->toBe(1);
    expect((float) $log->total_setoran)->toBe(50000.0);

    $karyawan = Karyawan::where('user_id', $emp->id)->first();
    expect($karyawan)->not->toBeNull();

    $acc = $karyawan->simpananAccount;
    expect($acc)->not->toBeNull();
    expect((float) $acc->saldo_pokok)->toBe(15000.0);
    expect((float) $acc->saldo_wajib)->toBe(2500.0);
    expect((float) $acc->saldo_sukarela)->toBe(32500.0);
    expect((float) $acc->total_saldo)->toBe(50000.0);

    expect(fn () => $service->executeSyncFromPayroll(11, 2026, '2026-12', true, $admin->id))
        ->toThrow(ValidationException::class);
});

test('penarikan menahan simpanan pokok dan memotong sukarela dulu lalu wajib saat approve', function () {
    $admin = User::factory()->create(['is_active' => true, 'username' => 'admin_wd']);
    $admin->assignRole('hr');

    $emp = User::factory()->create(['is_active' => true, 'name' => 'Siti Aminah', 'username' => 'siti_wd']);
    $emp->assignRole('fo');

    $karyawan = Karyawan::create([
        'user_id' => $emp->id,
        'kode_karyawan' => 'KRY0010',
        'nama' => 'Siti Aminah',
        'no_rekening' => '7200001111',
        'status' => 'AKTIF',
    ]);

    $acc = SimpananAccount::create([
        'karyawan_id' => $karyawan->id,
        'saldo_pokok' => 15000,
        'saldo_wajib' => 10000,
        'saldo_sukarela' => 75000,
        'total_penarikan' => 0,
        'total_saldo' => 100000,
    ]);

    $service = app(SimpananService::class);

    expect(fn () => $service->requestWithdrawal($acc, $emp->id, 90000, '7200001111', 'Tes'))
        ->toThrow(ValidationException::class);

    $wd = $service->requestWithdrawal($acc, $emp->id, 80000, '7200001111', 'Keperluan');
    $service->approveWithdrawal($wd, $admin->id, 'Transfer BSI');

    $acc->refresh();
    expect((float) $acc->saldo_pokok)->toBe(15000.0);
    expect((float) $acc->saldo_sukarela)->toBe(0.0);
    expect((float) $acc->saldo_wajib)->toBe(5000.0);
    expect((float) $acc->total_penarikan)->toBe(80000.0);
    expect((float) $acc->total_saldo)->toBe(20000.0);
});

test('hak akses finance, hr, superadmin bisa buka /karyawan & /simpanan sedangkan fo hanya /simpanan-saya', function () {
    $finance = User::factory()->create(['is_active' => true, 'username' => 'fin_test']);
    $finance->assignRole('finance');

    $fo = User::factory()->create(['is_active' => true, 'username' => 'fo_test']);
    $fo->assignRole('fo');

    $this->actingAs($finance)->get(route('karyawan.index'))->assertOk();
    $this->actingAs($finance)->get(route('simpanan.index'))->assertOk();
    $this->actingAs($finance)->get(route('simpanan.withdrawals.index'))->assertOk();
    $this->actingAs($finance)->get(route('simpanan.settings'))->assertOk();

    $this->actingAs($fo)->get(route('karyawan.index'))->assertForbidden();
    $this->actingAs($fo)->get(route('simpanan.index'))->assertForbidden();
    $this->actingAs($fo)->get(route('simpanan-saya.index'))->assertOk();
});

test('tombol tarik dari user dan tarik dari karyawan berjalan 1 klik tanpa duplikasi', function () {
    $hr = User::factory()->create(['is_active' => true, 'name' => 'HR Admin', 'username' => 'hr_pull']);
    $hr->assignRole('hr');

    $u1 = User::factory()->create(['is_active' => true, 'name' => 'Karyawan Satu', 'username' => 'kry_satu']);
    $u2 = User::factory()->create(['is_active' => true, 'name' => 'Karyawan Dua', 'username' => 'kry_dua']);

    // 1. Tarik semua User -> Karyawan
    $this->actingAs($hr)->post(route('karyawan.sync-users'))->assertRedirect(route('karyawan.index'));
    expect(Karyawan::count())->toBe(3); // hr, u1, u2
    expect(Karyawan::where('user_id', $u1->id)->exists())->toBeTrue();

    // Klik ulang -> tidak duplikat
    $this->actingAs($hr)->post(route('karyawan.sync-users'))->assertRedirect(route('karyawan.index'));
    expect(Karyawan::count())->toBe(3);

    // 2. Tarik semua Karyawan -> Rekening Simpanan
    $this->actingAs($hr)->post(route('simpanan.sync-karyawan'))->assertRedirect(route('simpanan.index'));
    expect(SimpananAccount::count())->toBe(3);

    // Klik ulang -> tidak duplikat
    $this->actingAs($hr)->post(route('simpanan.sync-karyawan'))->assertRedirect(route('simpanan.index'));
    expect(SimpananAccount::count())->toBe(3);
});

test('simpanan wajib hanya dipotong maksimal sekali per bulan, setoran berikutnya di bulan yang sama masuk sukarela 100%', function () {
    $admin = User::factory()->create(['is_active' => true, 'username' => 'admin_wajib_cap']);
    $admin->assignRole('finance');

    $karyawan = Karyawan::create([
        'kode_karyawan' => 'KRY0099',
        'nama' => 'Tes Wajib Bulanan',
        'status' => 'AKTIF',
    ]);

    $acc = SimpananAccount::create([
        'karyawan_id' => $karyawan->id,
        'saldo_pokok' => 15000,
        'saldo_wajib' => 0,
        'saldo_sukarela' => 0,
        'total_penarikan' => 0,
        'total_saldo' => 15000,
    ]);

    $service = app(SimpananService::class);

    // Setoran ke-1 di Desember 2026: 10.000 -> Wajib 2.500, Sukarela 7.500
    $trx1 = $service->recordManualTransaction($acc, 'setoran_manual', 10000, '2026-12-10', 'Setoran 1 Des', $admin->id);
    expect((float) $trx1->amount_pokok)->toBe(0.0);
    expect((float) $trx1->amount_wajib)->toBe(2500.0);
    expect((float) $trx1->amount_sukarela)->toBe(7500.0);

    // Setoran ke-2 di bulan YANG SAMA (Desember 2026): 200.000 -> Wajib 0, Sukarela 200.000
    $trx2 = $service->recordManualTransaction($acc, 'setoran_manual', 200000, '2026-12-22', 'Setoran 2 Des', $admin->id);
    expect((float) $trx2->amount_pokok)->toBe(0.0);
    expect((float) $trx2->amount_wajib)->toBe(0.0);
    expect((float) $trx2->amount_sukarela)->toBe(200000.0);

    // Setoran di bulan BERIKUTNYA (Januari 2027): 50.000 -> Wajib 2.500 lagi, Sukarela 47.500
    $trx3 = $service->recordManualTransaction($acc, 'setoran_manual', 50000, '2027-01-05', 'Setoran Jan', $admin->id);
    expect((float) $trx3->amount_pokok)->toBe(0.0);
    expect((float) $trx3->amount_wajib)->toBe(2500.0);
    expect((float) $trx3->amount_sukarela)->toBe(47500.0);
});

test('setoran massal mengisi semua karyawan aktif sekaligus dan melewati yang non aktif atau sudah setor', function () {
    $admin = User::factory()->create(['is_active' => true, 'username' => 'admin_bulk']);
    $admin->assignRole('finance');

    $k1 = Karyawan::create(['kode_karyawan' => 'KRY0101', 'nama' => 'Aktif 1', 'wilayah' => 'Kalimantan', 'status' => 'AKTIF']);
    $k2 = Karyawan::create(['kode_karyawan' => 'KRY0102', 'nama' => 'Aktif 2', 'wilayah' => 'Kalimantan', 'status' => 'AKTIF']);
    $k3 = Karyawan::create(['kode_karyawan' => 'KRY0103', 'nama' => 'Non Aktif', 'wilayah' => 'Kalimantan', 'status' => 'NON AKTIF']);

    $a1 = SimpananAccount::create(['karyawan_id' => $k1->id, 'saldo_pokok' => 15000, 'total_saldo' => 15000]);
    $a2 = SimpananAccount::create(['karyawan_id' => $k2->id, 'saldo_pokok' => 0, 'total_saldo' => 0]);
    $a3 = SimpananAccount::create(['karyawan_id' => $k3->id, 'saldo_pokok' => 15000, 'total_saldo' => 15000]);

    $this->actingAs($admin)->post(route('simpanan.bulk-deposit'), [
        'tanggal' => '2027-01-10',
        'jumlah' => 100000,
        'keterangan' => 'Setoran Januari 2027',
        'skip_already_deposited' => 1,
    ])->assertRedirect(route('simpanan.index'));

    $a1->refresh();
    $a2->refresh();
    $a3->refresh();

    // a1 sudah penuh pokok -> wajib 2.500, sukarela 97.500
    expect((float) $a1->saldo_wajib)->toBe(2500.0);
    expect((float) $a1->saldo_sukarela)->toBe(97500.0);
    expect((float) $a1->total_saldo)->toBe(115000.0);

    // a2 belum punya pokok -> pokok 15.000, wajib 2.500, sukarela 82.500
    expect((float) $a2->saldo_pokok)->toBe(15000.0);
    expect((float) $a2->saldo_wajib)->toBe(2500.0);
    expect((float) $a2->saldo_sukarela)->toBe(82500.0);

    // a3 NON AKTIF tidak disentuh
    expect((float) $a3->total_saldo)->toBe(15000.0);

    // Klik ulang di bulan sama dengan skip aktif -> tidak menambah saldo lagi
    $this->actingAs($admin)->post(route('simpanan.bulk-deposit'), [
        'tanggal' => '2027-01-20',
        'jumlah' => 100000,
        'skip_already_deposited' => 1,
    ])->assertRedirect(route('simpanan.index'));

    $a1->refresh();
    expect((float) $a1->total_saldo)->toBe(115000.0);
});

test('import excel setoran bulanan memproses nominal berbeda per karyawan dan melewati nominal 0', function () {
    $admin = User::factory()->create(['is_active' => true, 'username' => 'admin_bulk_xls']);
    $admin->assignRole('finance');

    $k1 = Karyawan::create(['kode_karyawan' => 'KRY0201', 'nama' => 'HO Satu', 'status' => 'AKTIF']);
    $k2 = Karyawan::create(['kode_karyawan' => 'KRY0202', 'nama' => 'Cabang Satu', 'status' => 'AKTIF']);
    $k3 = Karyawan::create(['kode_karyawan' => 'KRY0203', 'nama' => 'Cuti', 'status' => 'AKTIF']);

    $a1 = SimpananAccount::create(['karyawan_id' => $k1->id, 'saldo_pokok' => 15000, 'total_saldo' => 15000]);
    $a2 = SimpananAccount::create(['karyawan_id' => $k2->id, 'saldo_pokok' => 15000, 'total_saldo' => 15000]);
    $a3 = SimpananAccount::create(['karyawan_id' => $k3->id, 'saldo_pokok' => 15000, 'total_saldo' => 15000]);

    $import = new \App\Imports\SimpananBulkDepositImport('2027-02-10', true, 'Setoran Feb 2027', $admin->id);
    $import->collection(collect([
        ['id_karyawan' => 'KRY0201', 'nominal_setoran' => 200000, 'keterangan' => 'HO Feb'],
        ['id_karyawan' => 'KRY0202', 'nominal_setoran' => 50000, 'keterangan' => ''],
        ['id_karyawan' => 'KRY0203', 'nominal_setoran' => 0, 'keterangan' => ''],
    ]));

    expect($import->processedCount)->toBe(2);
    expect($import->totalAmount)->toBe(250000.0);

    $a1->refresh();
    $a2->refresh();
    $a3->refresh();

    expect((float) $a1->saldo_wajib)->toBe(2500.0);
    expect((float) $a1->saldo_sukarela)->toBe(197500.0);
    expect((float) $a2->saldo_wajib)->toBe(2500.0);
    expect((float) $a2->saldo_sukarela)->toBe(47500.0);
    expect((float) $a3->total_saldo)->toBe(15000.0);
});

test('halaman arus kas bisa diakses dan fitur ralat & hapus transaksi menghitung ulang saldo otomatis', function () {
    $admin = User::factory()->create(['is_active' => true, 'username' => 'admin_cashflow']);
    $admin->assignRole('finance');

    $karyawan = Karyawan::create(['kode_karyawan' => 'KRY0301', 'nama' => 'Ralat User', 'status' => 'AKTIF']);
    $acc = SimpananAccount::create(['karyawan_id' => $karyawan->id]);

    $service = app(SimpananService::class);
    $today = now()->toDateString();
    $trx1 = $service->recordManualTransaction($acc, 'setoran_manual', 50000, $today, 'Setoran 1', $admin->id);
    $trx2 = $service->recordManualTransaction($acc, 'setoran_manual', 100000, $today, 'Setoran salah nominal', $admin->id);

    $acc->refresh();
    expect((float) $acc->total_saldo)->toBe(150000.0);

    // Halaman Arus Kas bisa dibuka
    $this->actingAs($admin)->get(route('simpanan.cashflow'))->assertOk();

    // Ralat trx2 (masih dalam H+3): dari sukarela 100.000 menjadi 50.000
    $this->actingAs($admin)->put(route('simpanan.transactions.update', $trx2), [
        'tanggal' => $today,
        'amount_pokok' => 0,
        'amount_wajib' => 0,
        'amount_sukarela' => 50000,
        'keterangan' => 'Ralat nominal jadi 50rb',
    ])->assertRedirect();

    $acc->refresh();
    $trx2->refresh();
    expect((float) $acc->total_saldo)->toBe(100000.0);
    expect((float) $trx2->saldo_after)->toBe(100000.0);

    // Hapus trx2 -> saldo kembali ke 50.000
    $this->actingAs($admin)->delete(route('simpanan.transactions.destroy', $trx2))->assertRedirect();

    $acc->refresh();
    expect((float) $acc->total_saldo)->toBe(50000.0);
    expect((float) $acc->saldo_pokok)->toBe(15000.0);
    expect((float) $acc->saldo_wajib)->toBe(2500.0);
    expect((float) $acc->saldo_sukarela)->toBe(32500.0);
});

test('ringkasan card simpanan ikut terfilter berdasarkan search, status, dan wilayah', function () {
    $k1 = Karyawan::create(['kode_karyawan' => 'KRY0401', 'nama' => 'HR Kalimantan', 'wilayah' => 'Kalimantan', 'status' => 'AKTIF']);
    $k2 = Karyawan::create(['kode_karyawan' => 'KRY0402', 'nama' => 'FO Riau', 'wilayah' => 'Riau', 'status' => 'AKTIF']);
    $k3 = Karyawan::create(['kode_karyawan' => 'KRY0403', 'nama' => 'HR Resign', 'wilayah' => 'Kalimantan', 'status' => 'NON AKTIF']);

    SimpananAccount::create(['karyawan_id' => $k1->id, 'saldo_pokok' => 15000, 'saldo_wajib' => 2500, 'saldo_sukarela' => 200000, 'total_saldo' => 217500]);
    SimpananAccount::create(['karyawan_id' => $k2->id, 'saldo_pokok' => 15000, 'saldo_wajib' => 2500, 'saldo_sukarela' => 100000, 'total_saldo' => 117500]);
    SimpananAccount::create(['karyawan_id' => $k3->id, 'saldo_pokok' => 15000, 'saldo_wajib' => 0, 'saldo_sukarela' => 0, 'total_saldo' => 15000]);

    $service = app(SimpananService::class);
    $filtered = $service->getSummary('AKTIF', 'Kalimantan', 'hr');

    expect($filtered['total_saldo'])->toBe(217500.0);
    expect($filtered['karyawan_aktif'])->toBe(1);
    expect($filtered['karyawan_non_aktif'])->toBe(0);
});

test('ralat melewati H+3 hari ditolak untuk finance/hr dan hanya boleh superadmin dengan konfirmasi', function () {
    $finance = User::factory()->create(['is_active' => true, 'username' => 'fin_h3']);
    $finance->assignRole('finance');

    $superadmin = User::factory()->create(['is_active' => true, 'username' => 'sa_h3']);
    $superadmin->assignRole('superadmin');

    $karyawan = Karyawan::create(['kode_karyawan' => 'KRY0501', 'nama' => 'Tes H+3', 'status' => 'AKTIF']);
    $acc = SimpananAccount::create(['karyawan_id' => $karyawan->id]);

    $service = app(SimpananService::class);
    $oldDate = now()->subDays(5)->toDateString();
    $oldTrx = $service->recordManualTransaction($acc, 'setoran_manual', 50000, $oldDate, 'Transaksi 5 hari lalu', $finance->id);

    expect($oldTrx->isPastEditWindow())->toBeTrue();

    // Finance ditolak (403) untuk ralat maupun hapus > H+3
    $this->actingAs($finance)->put(route('simpanan.transactions.update', $oldTrx), [
        'tanggal' => $oldDate,
        'amount_pokok' => 15000,
        'amount_wajib' => 2500,
        'amount_sukarela' => 10000,
    ])->assertForbidden();

    $this->actingAs($finance)->delete(route('simpanan.transactions.destroy', $oldTrx))
        ->assertForbidden();

    // Superadmin tanpa confirm_override gagal validasi
    $this->actingAs($superadmin)->put(route('simpanan.transactions.update', $oldTrx), [
        'tanggal' => $oldDate,
        'amount_pokok' => 15000,
        'amount_wajib' => 2500,
        'amount_sukarela' => 10000,
    ])->assertSessionHasErrors('confirm_override');

    // Superadmin dengan confirm_override = 1 berhasil meralat
    $this->actingAs($superadmin)->put(route('simpanan.transactions.update', $oldTrx), [
        'tanggal' => $oldDate,
        'amount_pokok' => 15000,
        'amount_wajib' => 2500,
        'amount_sukarela' => 10000,
        'keterangan' => 'Ralat Superadmin',
        'confirm_override' => 1,
    ])->assertRedirect();

    $acc->refresh();
    expect((float) $acc->total_saldo)->toBe(27500.0);
});

test('pengajuan penarikan menggenerate dokumen PDF dan link WA Admin sesuai pengaturan', function () {
    $finance = User::factory()->create(['is_active' => true, 'username' => 'fin_pdf']);
    $finance->assignRole('finance');

    $emp = User::factory()->create(['is_active' => true, 'name' => 'Siska Agustina', 'username' => 'siska_pdf']);
    $emp->assignRole('fo');

    // Simpan pengaturan No WA Admin (0812... otomatis jadi 62812...) & nama verifikator Finance
    $this->actingAs($finance)->post(route('simpanan.settings.update'), [
        'nominal_pokok' => 15000,
        'nominal_wajib' => 2500,
        'wa_admin' => '081234567890',
        'nama_verifikator_finance' => 'Siska Agustina',
    ])->assertRedirect(route('simpanan.settings'));

    $setting = SimpananSetting::current();
    expect($setting->wa_admin_formatted)->toBe('6281234567890');

    $karyawan = Karyawan::create([
        'user_id' => $emp->id,
        'kode_karyawan' => 'KRY0008',
        'nama' => 'SISKA AGUSTINA',
        'wilayah' => 'HEAD OFFICE',
        'no_rekening' => '7211810127',
        'status' => 'AKTIF',
    ]);

    $acc = SimpananAccount::create([
        'karyawan_id' => $karyawan->id,
        'saldo_pokok' => 15000,
        'saldo_wajib' => 102500,
        'saldo_sukarela' => 2582500,
        'total_penarikan' => 13300000,
        'total_saldo' => 2700000,
    ]);

    $service = app(SimpananService::class);
    $wd = $service->requestWithdrawal($acc, $emp->id, 1500000, '7211810127', 'Keperluan pribadi');

    $waUrl = $wd->buildWhatsappUrl($setting);
    expect($waUrl)->toStartWith('https://wa.me/6281234567890?text=');
    expect(urldecode($waUrl))->toContain('KRY0008')->toContain('1.500.000');

    // Karyawan bisa download PDF miliknya sendiri
    $pdfRes = $this->actingAs($emp)->get(route('simpanan-saya.pdf', $wd));
    $pdfRes->assertOk();
    expect($pdfRes->headers->get('content-type'))->toContain('application/pdf');

    // Admin/Finance bisa buka PDF pengajuan
    $adminPdfRes = $this->actingAs($finance)->get(route('simpanan.withdrawals.pdf', $wd));
    $adminPdfRes->assertOk();
    expect($adminPdfRes->headers->get('content-type'))->toContain('application/pdf');
});

test('tambah simpanan manual terarah memvalidasi pokok dan wajib bulanan', function () {
    $finance = User::factory()->create(['is_active' => true, 'username' => 'fin_target']);
    $finance->assignRole('finance');

    $karyawan = Karyawan::create(['kode_karyawan' => 'KRY0601', 'nama' => 'Tes Terarah', 'status' => 'AKTIF']);
    $acc = SimpananAccount::create(['karyawan_id' => $karyawan->id]);

    // 1. Tambah Pokok 15.000 -> sukses
    $this->actingAs($finance)->post(route('simpanan.transactions.store', $acc), [
        'target_simpanan' => 'pokok',
        'jumlah' => 15000,
        'tanggal' => '2026-12-23',
        'keterangan' => 'Pokok awal',
    ])->assertRedirect(route('simpanan.show', $acc));

    // Coba tambah Pokok lagi -> ditolak karena sudah 15.000
    $this->actingAs($finance)->post(route('simpanan.transactions.store', $acc), [
        'target_simpanan' => 'pokok',
        'jumlah' => 5000,
        'tanggal' => '2026-12-23',
    ])->assertSessionHasErrors('target_simpanan');

    // 2. Tambah Wajib 2.500 di Des 2026 -> sukses
    $this->actingAs($finance)->post(route('simpanan.transactions.store', $acc), [
        'target_simpanan' => 'wajib',
        'jumlah' => 2500,
        'tanggal' => '2026-12-23',
    ])->assertRedirect(route('simpanan.show', $acc));

    // Coba tambah Wajib lagi di bulan YANG SAMA -> ditolak
    $this->actingAs($finance)->post(route('simpanan.transactions.store', $acc), [
        'target_simpanan' => 'wajib',
        'jumlah' => 2500,
        'tanggal' => '2026-12-25',
    ])->assertSessionHasErrors('target_simpanan');

    // 3. Tambah Sukarela 50.000 -> selalu bisa
    $this->actingAs($finance)->post(route('simpanan.transactions.store', $acc), [
        'target_simpanan' => 'sukarela',
        'jumlah' => 50000,
        'tanggal' => '2026-12-23',
    ])->assertRedirect(route('simpanan.show', $acc));

    $acc->refresh();
    expect((float) $acc->saldo_pokok)->toBe(15000.0);
    expect((float) $acc->saldo_wajib)->toBe(2500.0);
    expect((float) $acc->saldo_sukarela)->toBe(50000.0);
    expect((float) $acc->total_saldo)->toBe(67500.0);
});

test('tambah user di /users/create otomatis membuat data karyawan dan rekening simpanan', function () {
    $hr = User::factory()->create(['is_active' => true, 'username' => 'hr_create_usr']);
    $hr->assignRole('hr');

    $this->actingAs($hr)->get(route('users.create'))->assertOk();

    $this->actingAs($hr)->post(route('users.store'), [
        'name' => 'Karyawan Baru Terintegrasi',
        'username' => 'karyawan_baru_01',
        'email' => 'karyawan_baru_01@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'fo',
        'is_active' => 1,
        'nik' => '6371042000999',
        'wilayah' => 'Kalimantan Selatan',
        'jabatan' => 'FO',
        'nama_bank' => 'BSI',
        'no_rekening' => '7200998877',
        'tanggal_masuk' => '2026-12-23',
        'buat_rekening_simpanan' => 1,
    ])->assertRedirect(route('users.index'));

    $newUser = User::where('username', 'karyawan_baru_01')->first();
    expect($newUser)->not->toBeNull();

    $karyawan = Karyawan::where('user_id', $newUser->id)->first();
    expect($karyawan)->not->toBeNull();
    expect($karyawan->nik)->toBe('6371042000999');
    expect($karyawan->no_rekening)->toBe('7200998877');
    expect($karyawan->simpananAccount)->not->toBeNull();
});
