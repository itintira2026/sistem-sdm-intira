<?php

namespace Tests\Feature\ELearning;

use App\Models\Division;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase8Wave6UxRefinementsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        Storage::fake('local');

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php',
            '2026_09_21_100939_add_division_id_to_users_table.php',
            '2026_02_24_132033_create_e_learning_karyawans_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone')->default('0800');
            $table->text('address')->default('Alamat Uji');
            $table->string('code')->unique();
            $table->string('timezone')->default('Asia/Makassar');
            $table->string('longitude')->nullable();
            $table->string('latitude')->nullable();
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

        foreach (range(1, 11) as $i) {
            $table = [1 => 'modules', 2 => 'courses', 3 => 'course_divisions', 4 => 'course_items', 5 => 'assessments', 6 => 'questions', 7 => 'question_options', 8 => 'assignments', 9 => 'attempts', 10 => 'attempt_answers', 11 => 'watch_logs'][$i];
            (require database_path(sprintf('migrations/2026_12_03_%06d_create_e_learning_%s_table.php', $i, $table)))->up();
        }
        (require database_path('migrations/2026_12_05_000001_add_best_post_test_score_to_e_learning_assignments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_add_video_error_tracking_to_e_learning_tables.php'))->up();
        (require database_path('migrations/2026_12_18_000001_add_semver_columns_to_e_learning_modules_table.php'))->up();
        (require database_path('migrations/2026_12_19_000001_add_excused_and_replacement_to_e_learning_assignments.php'))->up();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (ELearningPermissionService::ALL_ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function makeHr(): User
    {
        $user = User::create([
            'name' => 'HR Tester',
            'username' => 'hr_wave6',
            'email' => 'hr_wave6@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole('hr');

        return $user;
    }

    public function test_module_catalog_orders_by_updated_at_desc_and_displays_timestamp(): void
    {
        $hr = $this->makeHr();
        $div = Division::create(['name' => 'Operasional', 'code' => 'ops']);

        $older = ELearningModule::create([
            'title' => 'Alpha Lama',
            'slug' => 'alpha-lama',
            'division_id' => $div->id,
            'owner_division_id' => $div->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/a',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        $older->forceFill(['updated_at' => now()->subDays(5)])->saveQuietly();

        $newer = ELearningModule::create([
            'title' => 'Zeta Baru Diperbarui',
            'slug' => 'zeta-baru-diperbarui',
            'division_id' => $div->id,
            'owner_division_id' => $div->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/b',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        $newer->forceFill(['updated_at' => now()->subHour()])->saveQuietly();

        $this->actingAs($hr)->get(route('e-learning-karyawan.modules.index'))
            ->assertOk()
            ->assertSee('Diperbarui ')
            ->assertSeeInOrder(['Zeta Baru Diperbarui', 'Alpha Lama']);

        $this->get(route('e-learning-karyawan.modules.index', ['sort' => 'title_asc']))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Lama', 'Zeta Baru Diperbarui']);
    }

    public function test_module_form_has_youtube_duration_percentage_slider(): void
    {
        $hr = $this->makeHr();
        $module = ELearningModule::create([
            'title' => 'Video Slider',
            'slug' => 'video-slider',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'youtube_duration_seconds' => 200,
            'min_duration_seconds' => 160,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $this->actingAs($hr)->get(route('e-learning-karyawan.modules.edit', $module))
            ->assertOk()
            ->assertSee('id="min_duration_percent"', false)
            ->assertSee('Persentase Durasi Minimal Tonton')
            ->assertSee('minDurationPercent: 80', false);
    }

    public function test_assignment_create_includes_division_filter_metadata(): void
    {
        $hr = $this->makeHr();
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'ops']);
        $divFin = Division::create(['name' => 'Finance', 'code' => 'fin']);

        ELearningModule::create([
            'title' => 'Modul Ops',
            'slug' => 'modul-ops',
            'division_id' => $divOps->id,
            'owner_division_id' => $divOps->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/ops',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        ELearningModule::create([
            'title' => 'Modul Finance',
            'slug' => 'modul-fin',
            'division_id' => $divFin->id,
            'owner_division_id' => $divFin->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/fin',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $this->actingAs($hr)->get(route('e-learning-karyawan.assignments.create'))
            ->assertOk()
            ->assertSee('Filter Divisi Modul')
            ->assertSee('data-division-id="'.$divOps->id.'"', false)
            ->assertSee('data-division-id="'.$divFin->id.'"', false);
    }

    public function test_questions_manager_renders_tabs_persists_active_tab_and_shows_kkm_guidance(): void
    {
        $hr = $this->makeHr();
        $module = ELearningModule::create([
            'title' => 'Modul Tabs KKM',
            'slug' => 'modul-tabs-kkm',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $postTest = ELearningAssessment::create([
            'module_id' => $module->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 3,
            'is_active' => true,
        ]);
        foreach ([1, 2, 3, 4] as $n) {
            ELearningQuestion::create([
                'assessment_id' => $postTest->id,
                'question_type' => 'essay',
                'question_text' => "Soal {$n}",
                'points' => 15,
                'sort_order' => $n,
                'is_active' => true,
            ]);
        }

        $this->actingAs($hr)->get(route('e-learning-karyawan.modules.questions.index', $module))
            ->assertOk()
            ->assertSee('Pre-Test (0)')
            ->assertSee('Post-Test (4)')
            ->assertSee('Total Poin Soal Aktif:')
            ->assertSee('60 poin');

        $this->put(route('e-learning-karyawan.modules.assessments.update', [$module, 'pre_test']), [
            'is_active' => '1',
            'time_limit_minutes' => 15,
        ])->assertRedirect(route('e-learning-karyawan.modules.questions.index', ['module' => $module, 'tab' => 'pre_test']));
    }
}
