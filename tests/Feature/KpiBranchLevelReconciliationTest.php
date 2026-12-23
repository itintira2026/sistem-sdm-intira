<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ReportCategory;
use App\Models\ReportField;
use App\Models\ReportTarget;
use App\Models\ReportTemplateItem;
use App\Models\User;
use App\Services\KpiDataLoader;
use App\Services\KpiReportPresenter;
use App\Services\KpiResultService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KpiBranchLevelReconciliationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php',
            '2026_09_21_100939_add_division_id_to_users_table.php',
            '2026_09_22_102528_create_tasks_table.php',
            '2026_09_22_102802_create_task_assignees_table.php',
            '2026_09_22_102820_create_task_entries_table.php',
            '2026_02_02_062131_create_daily_report_fos_table.php',
            '2026_02_12_085735_create_report_categories_table.php',
            '2026_02_12_085800_create_report_fields_table.php',
            '2026_02_12_085904_create_daily_report_fo_details_table.php',
            '2026_10_28_051718__add_scoring_rules_to_report_fields.php',
            '2026_10_28_094253_create_report_template_items_table.php',
            '2026_10_28_151535_add_weight_and_pass_fail.php',
            '2026_10_28_101746_create_report_targets_tablecreate_report_targets_table.php',
            '2026_10_29_120515_add_input_source_and_limits.php',
            '2026_11_02_142306_create_kpi_result_snapshots_table.php',
            '2026_11_03_123240_add_daily_source_and_file_type.php',
            '2026_11_03_123316_create_role_daily_report_tables.php',
            '2026_11_04_084235_add_auto_source_to_report_template_items.php',
            '2026_11_06_230014_add_note_to_report_targets.php',
            '2026_11_11_092747_add_owner_division_to_report_fields.php',
            '2026_11_13_000001_add_kpi_compositions_and_task_input_policy.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('branch_users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_manager')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['superadmin', 'fo', 'manager', 'korwil'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function makeUser(string $username, string $role): User
    {
        $user = User::create([
            'name' => ucwords(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_branch_level_upload_targets_are_resolved_for_fo_and_deduplicated_for_manager(): void
    {
        $month = Carbon::create(2026, 12, 1);

        $branchA = Branch::create(['name' => 'Cabang Denpasar', 'code' => 'DPS', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'Cabang Gianyar', 'code' => 'GNY', 'is_active' => true]);

        $superadmin = $this->makeUser('superadmin_kpi', 'superadmin');
        $foA1 = $this->makeUser('fo_dps_1', 'fo');
        $foA2 = $this->makeUser('fo_dps_2', 'fo');
        $foNoBranch = $this->makeUser('fo_no_branch', 'fo');
        $am = $this->makeUser('am_bali', 'manager');

        $foA1->branches()->attach($branchA->id, ['is_manager' => false, 'is_active' => true]);
        $foA2->branches()->attach($branchA->id, ['is_manager' => false, 'is_active' => true]);
        $am->branches()->attach($branchA->id, ['is_manager' => true, 'is_active' => true]);
        $am->branches()->attach($branchB->id, ['is_manager' => true, 'is_active' => true]);

        $category = ReportCategory::create([
            'name' => 'Finance',
            'code' => 'finance',
            'order' => 1,
            'is_active' => true,
        ]);

        $simpananField = ReportField::create([
            'category_id' => $category->id,
            'code' => 'keu_simpanan_cabang',
            'name' => 'Simpanan cabang',
            'input_type' => 'number',
            'input_source' => 'upload',
            'level' => 'branch',
            'formula' => 'ratio',
            'direction' => 'higher_better',
            'score_division' => 'finance',
            'order' => 1,
            'is_active' => true,
        ]);

        $japoField = ReportField::create([
            'category_id' => $category->id,
            'code' => 'keu_japo',
            'name' => 'Japo',
            'input_type' => 'number',
            'input_source' => 'upload',
            'level' => 'user',
            'formula' => 'ratio',
            'direction' => 'higher_better',
            'score_division' => 'finance',
            'order' => 2,
            'is_active' => true,
        ]);

        // FO template items (activated)
        \Illuminate\Support\Facades\DB::table('report_template_items')->insert([
            [
                'subject_key' => 'role:fo',
                'period_month' => $month->toDateString(),
                'field_id' => $simpananField->id,
                'is_kpi' => true,
                'weight' => 15,
                'level' => 'branch',
                'rollup' => 'self',
                'activated_at' => now(),
                'activated_by' => $superadmin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'subject_key' => 'role:fo',
                'period_month' => $month->toDateString(),
                'field_id' => $japoField->id,
                'is_kpi' => true,
                'weight' => 50,
                'level' => 'user',
                'rollup' => 'self',
                'activated_at' => now(),
                'activated_by' => $superadmin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'subject_key' => 'role:manager',
                'period_month' => $month->toDateString(),
                'field_id' => $simpananField->id,
                'is_kpi' => true,
                'weight' => 15,
                'level' => 'branch',
                'rollup' => 'managed',
                'activated_at' => now(),
                'activated_by' => $superadmin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Branch-level target uploaded via /target-kpi?level=branch
        \Illuminate\Support\Facades\DB::table('report_targets')->insert([
            'period_month' => $month->toDateString(),
            'subject_type' => 'branch',
            'subject_id' => $branchA->id,
            'field_id' => $simpananField->id,
            'target' => 100,
            'actual' => 80,
            'note' => 'Target simpanan cabang DPS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // User-level target for FO A1
        \Illuminate\Support\Facades\DB::table('report_targets')->insert([
            'period_month' => $month->toDateString(),
            'subject_type' => 'user',
            'subject_id' => $foA1->id,
            'field_id' => $japoField->id,
            'target' => 100,
            'actual' => 95,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Direct loader check
        $loader = app(KpiDataLoader::class);
        $loaded = $loader->forUsers(
            [$foA1->id, $foNoBranch->id],
            $month,
            [$simpananField->id, $japoField->id],
            [],
            [$simpananField->id],
            [$foA1->id => $branchA->id]
        );

        $this->assertSame(80.0, $loaded[$foA1->id][$simpananField->id]['value']);
        $this->assertSame(100.0, $loaded[$foA1->id][$simpananField->id]['target']);
        $this->assertSame(95.0, $loaded[$foA1->id][$japoField->id]['value']);
        $this->assertNull($loaded[$foNoBranch->id][$simpananField->id]['value']);

        // 2. Reconciliation presenter & controller detail endpoint for FO
        $report = app(KpiReportPresenter::class)->build('fo', $month, null, [$foA1->id, $foNoBranch->id]);
        $rowsByUser = collect($report['rows'])->keyBy(fn ($r) => $r['user']->id);

        $foA1Items = collect($rowsByUser[$foA1->id]['items'])->keyBy('field_id');
        $this->assertSame(80.0, $foA1Items[$simpananField->id]['value']);
        $this->assertSame(100.0, $foA1Items[$simpananField->id]['limit']);
        $this->assertSame('80%', $foA1Items[$simpananField->id]['label']);
        $this->assertContains('Target simpanan cabang DPS', $rowsByUser[$foA1->id]['notes']);

        $foNoBranchItems = collect($rowsByUser[$foNoBranch->id]['items'])->keyBy('field_id');
        $this->assertNull($foNoBranchItems[$simpananField->id]['value']);
        $this->assertSame('Belum ada data', $foNoBranchItems[$simpananField->id]['label']);

        $this->actingAs($superadmin)
            ->get(route('kpi-reconciliation.detail', ['user' => $foA1->id, 'role' => 'fo', 'month' => '2026-12']))
            ->assertOk()
            ->assertSee('Simpanan cabang')
            ->assertSee('80%');

        // 3. Manager rollup='managed' deduplicates foA1 & foA2 in same branchA (80, NOT 160)
        $amResult = app(KpiResultService::class)->forRole('manager', $month, [$am->id]);
        $amSimpanan = collect($amResult['rows'][$am->id]['divisions']['finance']['items'])->firstWhere('spec.field_id', $simpananField->id);
        $this->assertSame(80.0, $amSimpanan['value']);
        $this->assertSame(100.0, $amSimpanan['limit']);
    }
}
