<?php

namespace Tests\Feature\ELearning;

use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseDivision;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\MonitoringReportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase7CExcusedAndMigrationTest extends TestCase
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

    private function makeUser(string $username, string $role, ?Branch $branch = null, ?Division $division = null, bool $isActive = true): User
    {
        $user = User::create([
            'name' => ucwords(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => $isActive,
            'division_id' => $division?->id,
        ]);
        $user->assignRole($role);
        if ($branch) {
            $user->branches()->attach($branch->id, ['is_manager' => false, 'is_active' => true]);
        }

        return $user;
    }

    public function test_retroactive_excuse_clears_overdue_kpis_allows_course_completion_and_exports_cleanly(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bali', 'code' => 'BLI']);
        $div = Division::create(['name' => 'Operasional', 'code' => 'ops']);
        $hr = $this->makeUser('hr_excuse', 'hr', null, $div);
        $fo = $this->makeUser('fo_excuse', 'fo', $branch);

        $modA = ELearningModule::create([
            'title' => 'Modul A Normal',
            'slug' => 'modul-a-normal',
            'content_type' => 'assessment_only',
            'division_id' => $div->id,
            'owner_division_id' => $div->id,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        $modB = ELearningModule::create([
            'title' => 'Modul B Video Bermasalah',
            'slug' => 'modul-b-video-bermasalah',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'youtube_duration_seconds' => 60,
            'division_id' => $div->id,
            'owner_division_id' => $div->id,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $course = ELearningCourse::create([
            'title' => 'Event Wajib Q4',
            'target_role' => 'fo',
            'status' => 'published',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $div->id, 'is_completed' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $modA->id, 'division_id' => $div->id, 'sort_order' => 1, 'is_mandatory' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $modB->id, 'division_id' => $div->id, 'sort_order' => 2, 'is_mandatory' => true]);

        $courseAssign = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_name_snapshot' => $hr->name,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(10),
            'due_date' => now()->subDays(2),
            'status' => 'in_progress',
        ]);

        ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'parent_assignment_id' => $courseAssign->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $modA->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_name_snapshot' => $hr->name,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(10),
            'due_date' => now()->subDays(2),
            'completed_at' => now()->subDays(3),
            'final_score' => 90,
            'status' => 'passed',
        ]);

        $brokenChild = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'parent_assignment_id' => $courseAssign->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $modB->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_name_snapshot' => $hr->name,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(10),
            'due_date' => now()->subDays(2),
            'final_score' => 0,
            'status' => 'failed',
            'last_video_error_at' => now()->subDays(3),
            'last_video_error_code' => '150',
        ]);

        $this->assertTrue($brokenChild->is_overdue);

        // Retroactive excuse by HR weeks/days after due_date
        $this->actingAs($hr)->post(route('e-learning-karyawan.assignments.excuse', $brokenChild), [
            'excused_reason' => 'Video YouTube bermasalah sebelum tenggat waktu',
        ])->assertRedirect();

        $brokenChild->refresh();
        $courseAssign->refresh();

        $this->assertSame('excused', $brokenChild->status);
        $this->assertSame('Video YouTube bermasalah sebelum tenggat waktu', $brokenChild->excused_reason);
        $this->assertSame($hr->id, $brokenChild->excused_by_user_id);
        $this->assertSame($hr->name, $brokenChild->excused_by_name_snapshot);
        $this->assertNotNull($brokenChild->excused_at);
        $this->assertFalse($brokenChild->is_overdue);
        $this->assertSame(0, ELearningAssignment::query()->whereKey($brokenChild->id)->overdue()->count());

        // Parent Course automatically completes when remaining mandatory items are passed
        $this->assertSame('passed', $courseAssign->status);
        $this->assertNotNull($courseAssign->certificate_code);

        // Monitoring KPIs exclude excused from overdue, failed, and average_score denominator
        $kpis = app(MonitoringReportService::class)->summaryMetrics($hr);
        $this->assertSame(0, $kpis['overdue']);
        $this->assertSame(0, $kpis['failed']);
        $this->assertEquals(90.0, $kpis['averageScore']);

        // CSV exports show Dikecualikan (Kendala Materi) and 0 overdue
        $csvRes = $this->get(route('e-learning-karyawan.modules.export-csv', $modB));
        $csvRes->assertOk();
        $this->assertStringContainsString('Dikecualikan (Kendala Materi)', $csvRes->streamedContent());

        // Learner view displays excused standalone assignment in Zone 3 without red overdue
        $standaloneExcused = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $modB->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_name_snapshot' => $hr->name,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'due_date' => now()->subDay(),
            'status' => 'excused',
            'excused_reason' => 'Kendala akses video',
            'excused_by_user_id' => $hr->id,
            'excused_by_name_snapshot' => $hr->name,
            'excused_at' => now(),
        ]);

        $this->actingAs($fo)->get(route('e-learning-karyawan.learn.index'))
            ->assertOk()
            ->assertSee('Dikecualikan — Kendala Materi')
            ->assertSee('Kendala akses video');
    }

    public function test_non_authorized_roles_receive_403_on_excuse(): void
    {
        $branch = Branch::create(['name' => 'Cabang A', 'code' => 'CBA']);
        $branchOther = Branch::create(['name' => 'Cabang B', 'code' => 'CBB']);
        $divA = Division::create(['name' => 'Divisi A', 'code' => 'div-a']);
        $divB = Division::create(['name' => 'Divisi B', 'code' => 'div-b']);

        $hr = $this->makeUser('hr_auth', 'hr');
        $fo = $this->makeUser('fo_auth', 'fo', $branch);
        $manager = $this->makeUser('mgr_auth', 'manager', $branch);
        $unrelatedKorwil = $this->makeUser('korwil_other', 'korwil', $branchOther);
        $otherKadiv = $this->makeUser('kadiv_other', 'kadiv', null, $divB);

        $module = ELearningModule::create([
            'title' => 'Modul Auth Excuse',
            'slug' => 'modul-auth-excuse',
            'content_type' => 'assessment_only',
            'owner_role' => 'kadiv',
            'owner_division_id' => $divA->id,
            'is_active' => true,
        ]);

        $assignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now(),
            'status' => 'in_progress',
        ]);

        foreach ([$fo, $manager, $unrelatedKorwil, $otherKadiv] as $actor) {
            $this->actingAs($actor)->post(route('e-learning-karyawan.assignments.excuse', $assignment), [
                'excused_reason' => 'Percobaan akses tidak sah',
            ])->assertForbidden();
        }
    }

    public function test_replacing_youtube_url_migrates_only_active_incomplete_learners_and_preserves_course_linkage(): void
    {
        $branch = Branch::create(['name' => 'Cabang Makassar', 'code' => 'MKS', 'timezone' => 'Asia/Makassar']);
        $div = Division::create(['name' => 'Operasional', 'code' => 'ops']);
        $hr = $this->makeUser('hr_migrate', 'hr');

        $foIncompleteOverdue = $this->makeUser('fo_inc_overdue', 'fo', $branch, null, true);
        $foPassed = $this->makeUser('fo_passed', 'fo', $branch, null, true);
        $foWaitingReview = $this->makeUser('fo_review', 'fo', $branch, null, true);
        $foInactive = $this->makeUser('fo_inactive', 'fo', $branch, null, false);

        $module = ELearningModule::create([
            'title' => 'SOP Video Lama',
            'slug' => 'sop-video-lama',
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

        $course = ELearningCourse::create([
            'title' => 'Event Video Migrasi',
            'target_role' => 'fo',
            'status' => 'published',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);
        $parentCourseAssign = ELearningAssignment::create([
            'user_id' => $foIncompleteOverdue->id,
            'participant_name_snapshot' => $foIncompleteOverdue->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'status' => 'in_progress',
        ]);

        $assignEligible = ELearningAssignment::create([
            'user_id' => $foIncompleteOverdue->id,
            'participant_name_snapshot' => $foIncompleteOverdue->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'parent_assignment_id' => $parentCourseAssign->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'due_date' => now()->subDay(),
            'status' => 'in_progress',
        ]);

        $assignPassed = ELearningAssignment::create([
            'user_id' => $foPassed->id,
            'participant_name_snapshot' => $foPassed->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'status' => 'passed',
        ]);

        $assignReview = ELearningAssignment::create([
            'user_id' => $foWaitingReview->id,
            'participant_name_snapshot' => $foWaitingReview->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'status' => 'waiting_essay_review',
        ]);

        $assignInactive = ELearningAssignment::create([
            'user_id' => $foInactive->id,
            'participant_name_snapshot' => $foInactive->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'status' => 'assigned',
        ]);

        $foStandalone = $this->makeUser('fo_standalone_mig', 'fo', $branch, null, true);
        ELearningAssignment::create([
            'user_id' => $foStandalone->id,
            'participant_name_snapshot' => $foStandalone->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'due_date' => now()->subDay(),
            'status' => 'assigned',
        ]);

        $this->actingAs($hr)->put(route('e-learning-karyawan.modules.update', $module), [
            'title' => 'SOP Video Baru',
            'division_id' => $div->id,
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=jNQXAC9IVRw',
            'youtube_duration_seconds' => 90,
            'min_duration_seconds' => 60,
            'version_tier' => 'minor',
            'version_note' => 'Ganti video baru',
            'migrate_incomplete' => 'migrate',
            'migration_due_date' => now()->addDays(7)->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $cloned = ELearningModule::where('is_active', true)->firstOrFail();
        $this->assertSame('1.1.0', $cloned->version_label);

        $assignEligible->refresh();
        $this->assertSame('excused', $assignEligible->status);
        $this->assertStringContainsString('Digantikan oleh v1.1.0', (string) $assignEligible->excused_reason);
        $this->assertNotNull($assignEligible->replaced_by_assignment_id);

        $replacement = ELearningAssignment::findOrFail($assignEligible->replaced_by_assignment_id);
        $this->assertTrue($replacement->is_replacement);
        $this->assertSame($cloned->id, $replacement->assignable_id);
        $this->assertSame($parentCourseAssign->id, $replacement->parent_assignment_id);
        $this->assertSame('assigned', $replacement->status);

        // Skipped users remain untouched
        $this->assertSame('passed', $assignPassed->fresh()->status);
        $this->assertSame('waiting_essay_review', $assignReview->fresh()->status);
        $this->assertSame('assigned', $assignInactive->fresh()->status);
        $this->assertNull($assignInactive->fresh()->replaced_by_assignment_id);

        // Pengganti Materi badge renders in learner (standalone) & monitoring profile views
        $this->actingAs($foStandalone)->get(route('e-learning-karyawan.learn.index'))
            ->assertOk()
            ->assertSee('Pengganti Materi');

        $this->actingAs($hr)->get(route('e-learning-karyawan.monitoring.profile', $foIncompleteOverdue))
            ->assertOk()
            ->assertSee('Pengganti Materi');
    }
}
