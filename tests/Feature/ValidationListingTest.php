<?php

namespace Tests\Feature;

use App\Models\DailyReportFo;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ValidationListingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', config('database.default'));
        $this->withoutVite();
        Carbon::setTestNow('2026-11-19 12:00:00');
        foreach (['0001_01_01_000000_create_users_table.php', '2026_01_12_042648_create_permission_tables.php', '2026_09_21_100910_create_divisions_table.php', '2026_09_21_100939_add_division_id_to_users_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code');
            $t->string('timezone');
            $t->timestamps();
        });
        Schema::create('branch_users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('branch_id');
            $t->boolean('is_manager')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('report_categories', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name');
        });
        Schema::create('report_fields', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('category_id');
            $t->string('code');
            $t->string('name');
            $t->boolean('is_active');
            $t->integer('order')->default(0);
        });
        Schema::create('daily_report_fo', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('branch_id');
            $t->date('tanggal');
            $t->string('shift');
            $t->integer('slot');
            $t->time('slot_time');
            $t->timestamp('uploaded_at');
            $t->string('validation_status');
            $t->timestamps();
            $t->index(['tanggal', 'branch_id', 'validation_status'], 'idx_report_filter');
            $t->index(['user_id', 'uploaded_at'], 'idx_report_user_latest');
        });
        Schema::create('daily_report_fo_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('daily_report_fo_id');
            $t->unsignedBigInteger('field_id');
            $t->decimal('value_number', 15, 2);
            $t->index(['daily_report_fo_id', 'field_id']);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['superadmin', 'manager', 'korwil', 'kadiv', 'fo'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::create(['name' => 'Validation Admin', 'email' => 'admin@validation.test', 'username' => 'validation_admin', 'password' => 'test', 'is_active' => true]);
        $admin->assignRole('superadmin');
        $this->actingAs($admin);
        DB::table('report_categories')->insert(['id' => 1, 'code' => 'metrik_bisnis', 'name' => 'Metrik']);
        DB::table('report_fields')->insert(['id' => 1, 'code' => 'mb_omset', 'name' => 'Omset', 'category_id' => 1, 'is_active' => true]);
        foreach (range(1, 30) as $id) {
            DB::table('branches')->insert(['id' => $id, 'name' => 'Cabang '.$id, 'code' => 'TEST'.$id, 'timezone' => $id % 2 ? 'WIB' : 'WITA']);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seedReports(int $people): void
    {
        $users = [];
        $reports = [];
        $details = [];
        $id = 0;
        foreach (range(1, $people) as $person) {
            $uid = $person + 100;
            $users[] = ['id' => $uid, 'name' => 'FO Contoh '.$person, 'username' => 'fo_'.$person, 'email' => 'fo'.$person.'@validation.test', 'password' => 'test', 'is_active' => true];
            foreach (range(1, 8) as $slot) {
                $id++;
                $reports[] = ['id' => $id, 'user_id' => $uid, 'branch_id' => ($person % 30) + 1, 'tanggal' => '2026-11-19', 'shift' => $slot <= 4 ? 'pagi' : 'siang', 'slot' => (($slot - 1) % 4) + 1, 'slot_time' => '10:00:00', 'uploaded_at' => '2026-11-19 '.sprintf('%02d:%02d:00', 8 + $slot, $person % 60), 'validation_status' => ['pending', 'checked', 'approved', 'rejected'][($slot - 1) % 4]];
                $details[] = ['daily_report_fo_id' => $id, 'field_id' => 1, 'value_number' => 100];
            }
        }
        foreach (array_chunk($users, 100) as $chunk) {
            DB::table('users')->insert($chunk);
        }
        foreach (array_chunk($reports, 100) as $chunk) {
            DB::table('daily_report_fo')->insert($chunk);
        }
        foreach (array_chunk($details, 100) as $chunk) {
            DB::table('daily_report_fo_details')->insert($chunk);
        }
    }

    public function test_large_listing_is_bounded_preserves_all_slots_and_avoids_join_count(): void
    {
        $this->seedReports(500);
        DB::enableQueryLog();
        $start = microtime(true);
        $response = $this->get(route('validation.index'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $reports = $response->viewData('reports');
        $this->assertCount(25, $reports);
        $this->assertSame(4000, $reports->total());
        $this->assertSame(1000, $response->viewData('stats')['approved']);
        $this->assertEquals(100000, $response->viewData('metrikTotals')['mb_omset']);
        $this->assertFalse(collect($queries)->contains(fn ($q) => str_contains(strtolower($q['query']), 'count(*) as aggregate') && str_contains(strtolower($q['query']), 'join')));
        $this->assertFalse(collect($queries)->contains(fn ($q) => str_contains($q['query'], 'date("tanggal")')));
        $this->assertLessThan(20, count($queries));
        // Reproduce the previous order: latest FO upload, then each of their reports (not just their newest slot).
        $base = DailyReportFo::whereDate('tanggal', '2026-11-19');
        $latest = (clone $base)->selectRaw('user_id, MAX(uploaded_at) as latest_upload')->groupBy('user_id');
        $expected = (clone $base)->joinSub($latest, 'latest', fn ($join) => $join->on('daily_report_fo.user_id', '=', 'latest.user_id'))->orderByDesc('latest.latest_upload')->orderBy('daily_report_fo.user_id')->orderByDesc('daily_report_fo.uploaded_at')->orderByDesc('daily_report_fo.id')->limit(25)->pluck('daily_report_fo.id')->all();
        $this->assertSame($expected, $reports->pluck('id')->all());
        $this->get(route('validation.index', ['per_page' => 50, 'page' => 2]))->assertOk()->assertViewHas('reports', fn ($p) => $p->count() === 50 && $p->total() === 4000);
        $this->get(route('validation.index', ['per_page' => 99999]))->assertOk()->assertViewHas('reports', fn ($p) => $p->count() === 25);
        $before = DB::select("EXPLAIN QUERY PLAN SELECT count(*) FROM daily_report_fo WHERE date(tanggal)='2026-11-19'");
        $after = DB::select("EXPLAIN QUERY PLAN SELECT count(*) FROM daily_report_fo WHERE tanggal='2026-11-19'");
        $this->assertStringContainsString('SEARCH', implode(' ', array_column(array_map(fn ($row) => (array) $row, $after), 'detail')));
        fwrite(STDOUT, "\nValidation fixture: 4000 reports, ".count($queries).' queries, initial HTTP '.round((microtime(true) - $start) * 1000)." ms (includes regression requests); date filter: indexed SEARCH.\n");
    }

    public function test_filters_stats_and_branch_authorization_remain_consistent(): void
    {
        $this->seedReports(40);
        $response = $this->get(route('validation.index', ['search' => 'fo_17', 'validation_status' => 'approved', 'shift' => 'pagi', 'branch_id' => 18]))->assertOk();
        $this->assertSame(1, $response->viewData('reports')->total());
        $this->assertSame(4, $response->viewData('stats')['total']);
        $this->assertEquals(100, $response->viewData('metrikTotals')['mb_omset']);
        $manager = User::create(['name' => 'AM Contoh', 'email' => 'am@validation.test', 'username' => 'validation_am', 'password' => 'test', 'is_active' => true]);
        $manager->assignRole('manager');
        DB::table('branch_users')->insert(['user_id' => $manager->id, 'branch_id' => 18, 'is_manager' => true, 'is_active' => true]);
        $this->actingAs($manager)->get(route('validation.index', ['branch_id' => 19]))->assertForbidden();
        $this->get(route('validation.index'))->assertOk()->assertViewHas('reports',fn ($p) => $p->total() === 8);
        $this->get(route('validation.index',['tanggal' => 'invalid']))->assertSessionHasErrors('tanggal');
    }
}
