<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LiveSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach (['0001_01_01_000000_create_users_table.php', '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php', '2026_09_21_100939_add_division_id_to_users_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('branches', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('code');
            $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('branch_users', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('branch_id'); $table->unsignedBigInteger('user_id');
            $table->boolean('is_manager')->default(false); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $admin = $this->user('admin', 'superadmin');
        $this->actingAs($admin);
    }

    private function user(string $name, string $role): User
    {
        $user = User::create(['name' => $name, 'username' => $name, 'email' => $name.'@example.test', 'password' => 'password', 'is_active' => true]);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }

    public function test_users_returns_only_matching_rows_and_preserves_role_and_pagination(): void
    {
        $this->user('search-fo-alpha', 'fo');
        $this->user('search-fo-beta', 'fo');
        $this->user('search-staff', 'staff');
        $this->get(route('users.index'))->assertOk()->assertSee('data-live-search="users-results"', false)
            ->assertSee('importModal')->assertSee('toggleDropdown');
        $response = $this->withHeader('X-Live-Search', '1')->get(route('users.index', ['search' => 'search-', 'role' => 'fo', 'per_page' => 1]));
        $response->assertOk()->assertHeader('X-Live-Search', '1')->assertViewIs('management_data.user.partials.results')
            ->assertSee('search-fo-')->assertDontSee('search-staff')->assertDontSee('<html', false)
            ->assertSee('data-live-pagination', false)->assertSee('role=fo')->assertSee('search=search-')->assertSee('per_page=1');
        $this->get(route('users.index', ['search' => 'no-such-user']))->assertOk()->assertSee('Tidak ada data pengguna');
        $this->get(route('users.index', ['search' => '']))->assertOk()->assertSee('search-staff');
    }

    public function test_branches_search_code_or_name_with_active_status_and_pagination(): void
    {
        Branch::create(['name' => 'Live Alpha', 'code' => 'LS-01', 'is_active' => true]);
        Branch::create(['name' => 'Live Beta', 'code' => 'LS-02', 'is_active' => true]);
        Branch::create(['name' => 'Live Inactive', 'code' => 'LS-03', 'is_active' => false]);
        $this->get(route('branches.index'))->assertOk()->assertSee('data-live-search="branches-results"', false)->assertSee('importModal');
        $this->withHeader('X-Live-Search', '1')->get(route('branches.index', ['search' => 'LS-', 'status' => '1', 'per_page' => 1]))
            ->assertOk()->assertHeader('X-Live-Search', '1')->assertViewIs('management_data.branch.partials.results')
            ->assertSee('Live Alpha')->assertDontSee('Live Inactive')->assertDontSee('<html', false)
            ->assertSee('data-live-pagination', false)->assertSee('status=1')->assertSee('search=LS-');
        $this->get(route('branches.index', ['search' => 'Live', 'status' => '0']))->assertOk()->assertSee('Live Inactive')->assertDontSee('Live Alpha');
        $this->get(route('branches.index', ['search' => 'unmatched']))->assertOk()->assertSee('Data cabang belum tersedia');
    }

    public function test_fragment_requests_do_not_bypass_access_control(): void
    {
        $this->actingAs($this->user('ordinary-fo', 'fo'));
        foreach (['users.index', 'branches.index'] as $route) {
            $this->withHeader('X-Live-Search', '1')->get(route($route))->assertForbidden();
        }
    }

    private function attendanceTable(): void
    {
        Schema::create('presensis', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('branch_id')->nullable();
            $table->date('tanggal'); $table->string('status'); $table->time('jam')->nullable();
            $table->string('photo')->nullable(); $table->string('photo_outfit')->nullable();
            $table->string('keterangan')->nullable(); $table->timestamps();
        });
    }

    public function test_payroll_search_keeps_status_pagination_and_existing_actions(): void
    {
        Branch::create(['name' => 'Payroll Alpha', 'code' => 'PAY-01', 'is_active' => true]);
        Branch::create(['name' => 'Payroll Beta', 'code' => 'PAY-02', 'is_active' => true]);
        Branch::create(['name' => 'Payroll Inactive', 'code' => 'PAY-03', 'is_active' => false]);
        $this->get(route('gaji-pokok.index'))->assertOk()->assertSee('data-live-search="payroll-results"', false)->assertSee('importModal');
        $this->withHeader('X-Live-Search', '1')->get(route('gaji-pokok.index', ['search' => 'PAY-', 'status' => '1', 'per_page' => 1]))
            ->assertOk()->assertHeader('X-Live-Search', '1')->assertViewIs('payroll.partials.results')
            ->assertSee('Payroll Alpha')->assertDontSee('Payroll Inactive')->assertDontSee('<html', false)
            ->assertSee('data-live-pagination', false)->assertSee('status=1')->assertSee('search=PAY-')->assertSee('toggleDropdown');
    }

    public function test_attendance_search_keeps_date_status_and_action_dates(): void
    {
        $this->attendanceTable();
        $present = $this->user('attendance-present', 'fo');
        $this->user('attendance-absent', 'fo');
        \App\Models\Presensi::create(['user_id' => $present->id, 'tanggal' => '2026-11-12', 'status' => 'CHECK_IN', 'jam' => '08:15:00']);
        $this->get(route('presensi.index', ['tanggal' => '2026-11-12']))->assertOk()
            ->assertSee('data-live-search="presensi-results"', false)->assertSee('modalExportAll');
        $query = ['tanggal' => '2026-11-12', 'search' => 'attendance-', 'status_presensi' => 'TIDAK_LENGKAP', 'per_page' => 1];
        $this->withHeader('X-Live-Search', '1')->get(route('presensi.index', $query))->assertOk()
            ->assertHeader('X-Live-Search', '1')->assertViewIs('presensi.partials.results')
            ->assertSee('attendance-present')->assertDontSee('attendance-absent')->assertSee('08:15:00')
            ->assertSee('value="2026-11-12"', false)->assertDontSee('<html', false)->assertSee('toggleDropdown');
        $query['tanggal'] = '2026-11-11';
        $this->get(route('presensi.index', $query))->assertOk()->assertDontSee('attendance-present');
    }

    public function test_photo_gallery_search_keeps_branch_date_type_and_preview_data(): void
    {
        $this->attendanceTable();
        $branch = Branch::create(['name' => 'Photo Branch', 'code' => 'PHOTO', 'is_active' => true]);
        $user = $this->user('photo-person', 'fo');
        \App\Models\Presensi::create(['user_id' => $user->id, 'branch_id' => $branch->id, 'tanggal' => '2026-11-12',
            'status' => 'CHECK_IN', 'jam' => '08:00:00', 'photo' => 'photos/in.jpg', 'photo_outfit' => 'photos/outfit.jpg']);
        \App\Models\Presensi::create(['user_id' => $user->id, 'branch_id' => $branch->id, 'tanggal' => '2026-11-12',
            'status' => 'CHECK_OUT', 'jam' => '17:00:00', 'photo' => 'photos/out.jpg']);
        $query = ['tanggal' => '2026-11-12', 'branch_id' => $branch->id, 'tipe' => 'OUTFIT', 'search' => 'photo-person'];
        $this->get(route('foto-presensi.index', $query))->assertOk()
            ->assertSee('data-live-search="fotoGrid"', false)->assertSee('fotoModal')->assertSee('downloadFoto');
        $this->withHeader('X-Live-Search', '1')->get(route('foto-presensi.index', $query))->assertOk()
            ->assertHeader('X-Live-Search', '1')->assertViewIs('foto-presensi.partials.results')
            ->assertSee('photo-person')->assertSee('photos/outfit.jpg')->assertDontSee('photos/out.jpg')
            ->assertSee('openFotoModal')->assertSee('data-live-meta="photo-count">1', false)->assertDontSee('<html', false);
        $query['tipe'] = 'CHECK_OUT';
        $this->get(route('foto-presensi.index', $query))->assertOk()->assertSee('photos/out.jpg')->assertDontSee('photos/outfit.jpg');
        $query['tanggal'] = '2026-11-11';
        $this->get(route('foto-presensi.index', $query))->assertOk()->assertSee('Tidak ada foto')
            ->assertSee('data-live-meta="photo-count">0', false);
    }
}
