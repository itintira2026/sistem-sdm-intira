<?php

namespace Tests\Feature\ELearning;

use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\ModuleBankService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase7BModuleVersioningTest extends TestCase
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

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (ELearningPermissionService::ALL_ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function makeUser(string $username, string $role, ?Branch $branch = null): User
    {
        $user = User::create([
            'name' => ucwords(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);
        if ($branch) {
            $user->branches()->attach($branch->id, ['is_manager' => false, 'is_active' => true]);
        }

        return $user;
    }

    public function test_bump_version_label_helper_and_draft_edits_keep_v1_0_0(): void
    {
        $this->assertSame('3.0.3', ModuleBankService::bumpVersionLabel('3.0.2', 'patch'));
        $this->assertSame('3.1.0', ModuleBankService::bumpVersionLabel('3.0.2', 'minor'));
        $this->assertSame('4.0.0', ModuleBankService::bumpVersionLabel('3.0.2', 'major'));

        $hr = $this->makeUser('hr_draft', 'hr');
        $div = Division::create(['name' => 'Operasional', 'code' => 'ops']);

        $this->actingAs($hr)->post(route('e-learning-karyawan.modules.store'), [
            'title' => 'Modul Draft Awal',
            'description' => 'Deskripsi awal',
            'division_id' => $div->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/draft-1',
            'min_duration_seconds' => 60,
        ])->assertRedirect();

        $module = ELearningModule::firstOrFail();
        $this->assertSame('1.0.0', $module->version_label);

        $this->get(route('e-learning-karyawan.modules.edit', $module))
            ->assertOk()
            ->assertDontSee('Tingkat Perubahan Versi');

        $this->put(route('e-learning-karyawan.modules.update', $module), [
            'title' => 'Modul Draft Revisi',
            'description' => 'Deskripsi revisi',
            'division_id' => $div->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/draft-2',
            'min_duration_seconds' => 90,
        ])->assertRedirect();

        $module->refresh();
        $this->assertSame(1, ELearningModule::count());
        $this->assertSame('1.0.0', $module->version_label);
        $this->assertSame('Modul Draft Revisi', $module->title);
    }

    public function test_used_module_patch_updates_in_place_and_rejects_non_typo_changes(): void
    {
        $hr = $this->makeUser('hr_patch', 'hr');
        $fo = $this->makeUser('fo_patch', 'fo');
        $div = Division::create(['name' => 'Bisnis', 'code' => 'bisnis']);

        $module = ELearningModule::create([
            'title' => 'SOP Penagihan Cabang',
            'slug' => 'sop-penagihan-cabang',
            'description' => 'Deskripsi lama',
            'division_id' => $div->id,
            'owner_division_id' => $div->id,
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'youtube_duration_seconds' => 120,
            'min_duration_seconds' => 60,
            'version' => 1,
            'version_label' => '1.0.0',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
            'is_active' => true,
        ]);

        ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_at' => now(),
            'status' => 'assigned',
        ]);

        $this->actingAs($hr)->get(route('e-learning-karyawan.modules.edit', $module))
            ->assertOk()
            ->assertSee('Tingkat Perubahan Versi')
            ->assertSee('Kecil (+0.0.1)')
            ->assertSee('Sedang (+0.1.0)')
            ->assertSee('Besar (+1.0.0)');

        // Typo-only edit with patch -> updates in-place, stays 1 row, bumps 1.0.0 -> 1.0.1
        $this->put(route('e-learning-karyawan.modules.update', $module), [
            'title' => 'SOP Penagihan Cabang (Perbaikan Typo)',
            'description' => 'Deskripsi diperbaiki',
            'division_id' => $div->id,
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'youtube_duration_seconds' => 120,
            'min_duration_seconds' => 60,
            'version_tier' => 'patch',
            'version_note' => 'Perbaiki typo judul',
        ])->assertRedirect();

        $module->refresh();
        $this->assertSame(1, ELearningModule::count());
        $this->assertTrue($module->is_active);
        $this->assertSame('1.0.1', $module->version_label);
        $this->assertSame('Perbaiki typo judul', $module->version_note);

        // Changing content_url with patch MUST be rejected
        $this->from(route('e-learning-karyawan.modules.edit', $module))
            ->put(route('e-learning-karyawan.modules.update', $module), [
                'title' => 'SOP Penagihan Cabang (Perbaikan Typo)',
                'description' => 'Deskripsi diperbaiki',
                'division_id' => $div->id,
                'content_type' => 'youtube',
                'content_url' => 'https://www.youtube.com/watch?v=jNQXAC9IVRw',
                'youtube_duration_seconds' => 120,
                'min_duration_seconds' => 60,
                'version_tier' => 'patch',
            ])->assertSessionHasErrors('version_tier');

        $this->assertSame(1, ELearningModule::count());
        $this->assertSame('1.0.1', $module->fresh()->version_label);
    }

    public function test_used_module_minor_and_major_cloning_from_3_0_2(): void
    {
        $hr = $this->makeUser('hr_clone', 'hr');
        $fo = $this->makeUser('fo_clone', 'fo');
        $div = Division::create(['name' => 'Kredit', 'code' => 'kredit']);

        $v302 = ELearningModule::create([
            'title' => 'SOP Kredit',
            'slug' => 'sop-kredit-v3',
            'division_id' => $div->id,
            'owner_division_id' => $div->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/v3',
            'min_duration_seconds' => 60,
            'version' => 3,
            'version_label' => '3.0.2',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
            'is_active' => true,
        ]);

        ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $v302->id,
            'assignment_sequence' => 1,
            'module_version' => 3,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_at' => now(),
            'status' => 'assigned',
        ]);

        // Minor bump: 3.0.2 -> 3.1.0
        $this->actingAs($hr)->put(route('e-learning-karyawan.modules.update', $v302), [
            'title' => 'SOP Kredit Revisi Slide',
            'division_id' => $div->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/v3-1',
            'min_duration_seconds' => 60,
            'version_tier' => 'minor',
            'version_note' => 'Revisi slide materi',
        ])->assertRedirect();

        $v310 = ELearningModule::where('is_active', true)->firstOrFail();
        $this->assertFalse($v302->fresh()->is_active);
        $this->assertSame(4, $v310->version);
        $this->assertSame('3.1.0', $v310->version_label);
        $this->assertSame('sop-kredit-v4', $v310->slug);
        $this->assertSame('Revisi slide materi', $v310->version_note);

        // Assign v310 and test Major bump: 3.1.0 -> 4.0.0
        ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $v310->id,
            'assignment_sequence' => 1,
            'module_version' => 4,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_at' => now(),
            'status' => 'assigned',
        ]);

        $this->put(route('e-learning-karyawan.modules.update', $v310), [
            'title' => 'SOP Kredit Total Baru',
            'division_id' => $div->id,
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/v4-0',
            'min_duration_seconds' => 120,
            'version_tier' => 'major',
            'version_note' => 'Ganti total SOP baru',
        ])->assertRedirect();

        $v400 = ELearningModule::where('is_active', true)->firstOrFail();
        $this->assertFalse($v310->fresh()->is_active);
        $this->assertSame(5, $v400->version);
        $this->assertSame('4.0.0', $v400->version_label);
        $this->assertSame('sop-kredit-v5', $v400->slug);
    }

    public function test_question_clone_on_used_module_bumps_minor_version_and_renders_uniformly_in_views_and_csv(): void
    {
        $hr = $this->makeUser('hr_qsync', 'hr');
        $fo = $this->makeUser('fo_qsync', 'fo');
        $branch = Branch::create(['name' => 'Cabang Denpasar', 'code' => 'DPS']);

        $module = ELearningModule::create([
            'title' => 'Modul Evaluasi SemVer',
            'slug' => 'modul-evaluasi-semver',
            'content_type' => 'assessment_only',
            'min_duration_seconds' => 0,
            'version' => 1,
            'version_label' => '1.0.0',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
            'is_active' => true,
        ]);

        $postTest = ELearningAssessment::create([
            'module_id' => $module->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 3,
            'is_active' => true,
        ]);

        $question = ELearningQuestion::create([
            'assessment_id' => $postTest->id,
            'question_type' => 'multiple_choice',
            'question_text' => 'Soal awal?',
            'points' => 100,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $optA = ELearningQuestionOption::create([
            'question_id' => $question->id,
            'option_text' => 'Benar',
            'is_correct' => true,
        ]);
        ELearningQuestionOption::create([
            'question_id' => $question->id,
            'option_text' => 'Salah',
            'is_correct' => false,
        ]);

        $assignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_at' => now(),
            'status' => 'passed',
            'final_score' => 100,
        ]);

        $attempt = ELearningAttempt::create([
            'assignment_id' => $assignment->id,
            'assessment_id' => $postTest->id,
            'attempt_number' => 1,
            'started_at' => now(),
            'status' => 'passed',
        ]);

        ELearningAttemptAnswer::create([
            'attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'selected_option_id' => $optA->id,
            'earned_points' => 100,
        ]);

        // Editing answered question triggers question clone and auto-bumps module minor version: 1.0.0 -> 1.1.0
        $this->actingAs($hr)->put(route('e-learning-karyawan.modules.questions.update', [$module, $question]), [
            'question_type' => 'multiple_choice',
            'question_text' => 'Soal revisi baru?',
            'points' => 100,
            'correct_option' => '0',
            'options' => [
                ['option_text' => 'Benar Revisi'],
                ['option_text' => 'Salah'],
            ],
        ])->assertRedirect();

        $module->refresh();
        $this->assertSame('1.1.0', $module->version_label);
        $this->assertSame('Pembaruan soal / evaluasi', $module->version_note);

        // Catalog and detail views display v1.1.0 and version_note
        $this->get(route('e-learning-karyawan.modules.index'))
            ->assertOk()
            ->assertSee('v1.1.0');

        $this->get(route('e-learning-karyawan.modules.show', $module))
            ->assertOk()
            ->assertSee('v1.1.0')
            ->assertSee('Pembaruan soal / evaluasi');

        // CSV export displays v1.1.0 in Versi Modul column
        $csvRes = $this->get(route('e-learning-karyawan.modules.export-csv', $module));
        $csvRes->assertOk();
        $csv = $csvRes->streamedContent();
        $this->assertStringContainsString('v1.1.0', $csv);
    }
}
