<?php

use App\Models\Branch;
use App\Models\BranchUser;
use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

uses(Tests\TestCase::class);

beforeEach(function () {
    $migrations = [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2026_01_12_042648_create_permission_tables.php',
        'database/migrations/2026_01_13_080301_create_branches_table.php',
        'database/migrations/2026_01_14_021413_create_branch_users_table.php',
        'database/migrations/2026_09_21_100910_create_divisions_table.php',
        'database/migrations/2026_09_21_100939_add_division_id_to_users_table.php',
        'database/migrations/2026_12_22_100000_create_karyawans_table.php',
        'database/migrations/2026_12_22_100002_create_simpanan_accounts_table.php',
    ];

    foreach ($migrations as $path) {
        Artisan::call('migrate', ['--path' => $path]);
    }

    config(['services.internal_sync.token' => 'secret-internal-token-123']);
});

test('mengembalikan HTTP 500 jika INTERNAL_SYNC_TOKEN belum dikonfigurasi', function () {
    config(['services.internal_sync.token' => null]);

    $this->postJson('/api/internal/fo/sync', [])
        ->assertStatus(500)
        ->assertJson(['success' => false]);
});

test('mengembalikan HTTP 401 jika header X-Internal-Token kosong atau salah', function () {
    // Tanpa header
    $this->postJson('/api/internal/fo/sync', [])
        ->assertStatus(401)
        ->assertJson(['success' => false]);

    // Token salah
    $this->withHeaders(['X-Internal-Token' => 'wrong-token'])
        ->postJson('/api/internal/fo/sync', [])
        ->assertStatus(401)
        ->assertJson(['success' => false]);
});

test('create FO baru membuat user, role fo, pivot branch_users, karyawan, simpanan, dan bisa login pakai email', function () {
    $branch = Branch::create([
        'code' => 'HO-BJM',
        'name' => 'Head Office Banjarmasin',
        'phone' => '0511000001',
        'address' => 'Banjarmasin',
        'is_active' => true,
    ]);

    $payload = [
        'name' => 'Budi FO',
        'username' => 'budifo',
        'email' => 'budi@intira.id',
        'password_hash' => Hash::make('RahasiaFO123!'),
        'phone' => '081234567890',
        'is_active' => true,
        'branches' => [
            ['code' => 'HO-BJM', 'name' => 'Head Office Banjarmasin'],
        ],
        'employee' => [
            'nik' => '6371042000123456',
            'hire_date' => '2026-01-10',
        ],
    ];

    $res = $this->withHeaders(['X-Internal-Token' => 'secret-internal-token-123'])
        ->postJson('/api/internal/fo/sync', $payload);

    $res->assertOk()
        ->assertJson([
            'success' => true,
            'message' => 'Akun FO berhasil disinkronkan.',
            'data' => [
                'email' => 'budi@intira.id',
                'username' => 'budifo',
                'is_new' => true,
                'synced_branches' => ['HO-BJM'],
            ],
        ]);

    $user = User::where('email', 'budi@intira.id')->first();
    expect($user)->not->toBeNull();
    expect($user->division_id)->toBeNull();
    expect($user->is_active)->toBeTrue();
    expect($user->hasRole('fo'))->toBeTrue();

    // Cek pivot branch_users
    $pivot = BranchUser::where('user_id', $user->id)->where('branch_id', $branch->id)->first();
    expect($pivot)->not->toBeNull();
    expect((bool) $pivot->is_manager)->toBeFalse();
    expect((bool) $pivot->is_active)->toBeTrue();

    // Cek karyawan & simpanan_accounts
    $karyawan = Karyawan::where('user_id', $user->id)->first();
    expect($karyawan)->not->toBeNull();
    expect($karyawan->nik)->toBe('6371042000123456');
    expect($karyawan->tanggal_masuk->format('Y-m-d'))->toBe('2026-01-10');
    expect(SimpananAccount::where('karyawan_id', $karyawan->id)->exists())->toBeTrue();

    // Cek bisa login via email + password (dari password_hash)
    $this->post('/login', [
        'email' => 'budi@intira.id',
        'password' => 'RahasiaFO123!',
    ])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

test('update FO existing bersifat idempoten, sync cabang, tidak duplikat, dan tidak menimpa data karyawans', function () {
    $branch1 = Branch::create(['code' => 'HO-BJM', 'name' => 'Head Office Banjarmasin', 'phone' => '0511000001', 'address' => 'Banjarmasin', 'is_active' => true]);
    $branch2 = Branch::create(['code' => 'CB-BJB', 'name' => 'Cabang Banjarbaru', 'phone' => '0511000002', 'address' => 'Banjarbaru', 'is_active' => true]);

    // Request 1: create
    $this->withHeaders(['X-Internal-Token' => 'secret-internal-token-123'])
        ->postJson('/api/internal/fo/sync', [
            'name' => 'Budi FO',
            'username' => 'budifo',
            'email' => 'budi@intira.id',
            'password' => 'PassAwal123',
            'phone' => '081111111111',
            'is_active' => true,
            'branches' => [['code' => 'HO-BJM', 'name' => 'Head Office Banjarmasin']],
            'employee' => ['nik' => '6371000000001', 'hire_date' => '2025-05-01'],
        ])
        ->assertOk()
        ->assertJsonPath('data.is_new', true);

    $user = User::where('email', 'budi@intira.id')->first();
    $karyawan = Karyawan::where('user_id', $user->id)->first();
    $karyawan->update(['no_rekening' => '7200999888', 'nik' => '6371999999999']);

    // Request 2: update existing (pindah cabang ke CB-BJB & ubah nama)
    $this->withHeaders(['X-Internal-Token' => 'secret-internal-token-123'])
        ->postJson('/api/internal/fo/sync', [
            'name' => 'Budi FO Updated',
            'username' => 'budifo',
            'email' => 'budi@intira.id',
            'phone' => '082222222222',
            'is_active' => true,
            'branches' => [['code' => 'CB-BJB', 'name' => 'Cabang Banjarbaru']],
            'employee' => ['nik' => '1111111111111', 'hire_date' => '2026-12-01'],
        ])
        ->assertOk()
        ->assertJson([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'email' => 'budi@intira.id',
                'username' => 'budifo',
                'is_new' => false,
                'synced_branches' => ['CB-BJB'],
            ],
        ]);

    expect(User::where('email', 'budi@intira.id')->count())->toBe(1);

    $user->refresh();
    expect($user->name)->toBe('Budi FO Updated');
    expect($user->phone)->toBe('082222222222');

    // Cabang lama nonaktif, cabang baru aktif
    expect((bool) BranchUser::where('user_id', $user->id)->where('branch_id', $branch1->id)->first()->is_active)->toBeFalse();
    expect((bool) BranchUser::where('user_id', $user->id)->where('branch_id', $branch2->id)->first()->is_active)->toBeTrue();

    // Data karyawans tidak tertimpa
    $karyawan->refresh();
    expect($karyawan->nik)->toBe('6371999999999');
    expect($karyawan->no_rekening)->toBe('7200999888');
});

test('username bentrok pada user baru otomatis ditambahkan suffix unik', function () {
    User::factory()->create([
        'is_active' => true,
        'username' => 'budifo',
        'email' => 'existing@intira.id',
    ]);

    $res = $this->withHeaders(['X-Internal-Token' => 'secret-internal-token-123'])
        ->postJson('/api/internal/fo/sync', [
            'name' => 'Budi Lain',
            'username' => 'budifo',
            'email' => 'budi.lain@intira.id',
            'is_active' => true,
        ]);

    $res->assertOk()
        ->assertJsonPath('data.is_new', true)
        ->assertJsonPath('data.username', 'budifo_2');
});

test('cabang belum ada otomatis dibuat di tabel branches dan langsung terpasang ke branch_users (case-insensitive)', function () {
    // Buat cabang existing dengan huruf kecil untuk uji case-insensitive
    Branch::create([
        'code' => 'ho-bjm',
        'name' => 'Head Office Banjarmasin',
        'phone' => '0511000001',
        'address' => 'Banjarmasin',
        'is_active' => true,
    ]);

    $res = $this->withHeaders(['X-Internal-Token' => 'secret-internal-token-123'])
        ->postJson('/api/internal/fo/sync', [
            'name' => 'FO Cabang Baru',
            'username' => 'fo_cabang_baru',
            'email' => 'fo.cabang@intira.id',
            'is_active' => true,
            'branches' => [
                ['code' => 'HO-BJM', 'name' => 'Head Office Banjarmasin'],
                ['code' => 'CB-PLK', 'name' => 'Cabang Palangkaraya'],
            ],
            'employee' => [
                'nik' => '6271012345678901',
                'hire_date' => '2026-02-15',
            ],
        ]);

    $res->assertOk()
        ->assertJsonPath('data.is_new', true)
        ->assertJsonPath('data.synced_branches', ['ho-bjm', 'CB-PLK']);

    expect(Branch::where('code', 'CB-PLK')->where('is_active', true)->exists())->toBeTrue();
    $user = User::where('email', 'fo.cabang@intira.id')->first();
    expect(BranchUser::where('user_id', $user->id)->where('is_active', true)->count())->toBe(2);
});

test('user FO existing tanpa karyawans atau dengan nik kosong otomatis diisi tanpa menimpa nik yang sudah ada', function () {
    // Kasus A: user existing belum punya record karyawans sama sekali
    $existingNoKaryawan = User::factory()->create([
        'is_active' => true,
        'name' => 'FO Lama',
        'username' => 'fo_lama',
        'email' => 'fo.lama@intira.id',
    ]);

    $this->withHeaders(['X-Internal-Token' => 'secret-internal-token-123'])
        ->postJson('/api/internal/fo/sync', [
            'name' => 'FO Lama',
            'username' => 'fo_lama',
            'email' => 'fo.lama@intira.id',
            'is_active' => true,
            'employee' => [
                'nik' => '6371000011112222',
                'hire_date' => '2025-08-01',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.is_new', false);

    $k1 = Karyawan::where('user_id', $existingNoKaryawan->id)->first();
    expect($k1)->not->toBeNull();
    expect($k1->nik)->toBe('6371000011112222');
    expect($k1->tanggal_masuk->format('Y-m-d'))->toBe('2025-08-01');
    expect(SimpananAccount::where('karyawan_id', $k1->id)->exists())->toBeTrue();

    // Kasus B: user existing sudah punya karyawans tapi nik & tanggal_masuk masih null -> diisi
    $existingEmptyNik = User::factory()->create([
        'is_active' => true,
        'name' => 'FO Kosong NIK',
        'username' => 'fo_kosong_nik',
        'email' => 'fo.kosong@intira.id',
    ]);
    $k2 = Karyawan::create([
        'user_id' => $existingEmptyNik->id,
        'kode_karyawan' => 'KRY0999',
        'nama' => 'FO Kosong NIK',
        'nik' => null,
        'tanggal_masuk' => null,
        'status' => 'AKTIF',
    ]);

    $this->withHeaders(['X-Internal-Token' => 'secret-internal-token-123'])
        ->postJson('/api/internal/fo/sync', [
            'name' => 'FO Kosong NIK',
            'username' => 'fo_kosong_nik',
            'email' => 'fo.kosong@intira.id',
            'is_active' => true,
            'employee' => [
                'nik' => '6371888877776666',
                'hire_date' => '2026-03-01',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.is_new', false);

    $k2->refresh();
    expect($k2->nik)->toBe('6371888877776666');
    expect($k2->tanggal_masuk->format('Y-m-d'))->toBe('2026-03-01');
});
