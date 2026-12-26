<?php

namespace Tests\Feature\ELearning;

use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseDivision;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\TimezoneResolverService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase5BOperationalEdgeCasesTest extends TestCase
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

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (ELearningPermissionService::ALL_ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function makeUser(string $username, string $role, ?Division $division = null, ?Branch $branch = null, bool $active = true): User
    {
        $user = User::create([
            'name' => ucwords(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => $active,
            'division_id' => $division?->id,
        ]);
        $user->assignRole($role);
        if ($branch) {
            $user->branches()->attach($branch->id, ['is_manager' => false, 'is_active' => true]);
        }

        return $user;
    }

    public function test_wita_due_date_2259_is_not_overdue_before_deadline_and_becomes_overdue_after(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 12, 0, 0, 'Asia/Makassar'));

        $witaBranch = Branch::create(['name' => 'Cabang Makassar', 'code' => 'MKS-TZ', 'timezone' => 'WITA', 'is_active' => true]);
        $fo = $this->makeUser('fo_wita', 'fo', null, $witaBranch);
        $module = ELearningModule::create([
            'title' => 'Modul WITA 22:59',
            'slug' => 'modul-wita-2259',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $tzResolver = app(TimezoneResolverService::class);
        $dueWita = $tzResolver->parseDueDateInBranch('2026-12-08 22:59:00', 'Asia/Makassar');

        $assignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $witaBranch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => null, // verifies user->branches() fallback to WITA
            'assigned_at' => now()->subHour(),
            'due_date' => $dueWita,
            'status' => 'assigned',
        ]);

        $this->assertFalse($assignment->fresh()->is_overdue);
        $this->assertSame([], ELearningAssignment::overdue()->pluck('id')->all());

        $this->actingAs($fo)->get(route('e-learning-karyawan.learn.index'))
            ->assertOk()
            ->assertDontSee('Tenggat Berakhir')
            ->assertSee('22:59')
            ->assertSee('WITA');

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 23, 5, 0, 'Asia/Makassar'));
        $this->assertTrue($assignment->fresh()->is_overdue);
        $this->assertSame([$assignment->id], ELearningAssignment::overdue()->pluck('id')->all());
    }

    public function test_exhausted_and_expired_assignments_lock_learner_actions_and_intro_displays_summary(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 10, 0, 0, 'Asia/Makassar'));

        $divOps = Division::create(['name' => 'Operasional', 'code' => 'ops']);
        $branch = Branch::create(['name' => 'Cabang Kendari', 'code' => 'KDI-LOCK', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $kadiv = $this->makeUser('kadiv_lock', 'kadiv', $divOps);
        $fo = $this->makeUser('fo_lock', 'fo', null, $branch);

        $module = ELearningModule::create([
            'title' => 'Modul Terkunci',
            'slug' => 'modul-terkunci',
            'content_type' => 'assessment_only',
            'owner_role' => 'kadiv',
            'owner_division_id' => $divOps->id,
            'is_active' => true,
        ]);
        $postTest = ELearningAssessment::create([
            'module_id' => $module->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 2,
            'is_active' => true,
        ]);
        $q = ELearningQuestion::create([
            'assessment_id' => $postTest->id,
            'question_type' => 'multiple_choice',
            'question_text' => 'Soal Uji',
            'points' => 10,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        ELearningQuestionOption::create(['question_id' => $q->id, 'option_text' => 'Benar', 'is_correct' => true]);

        $failedAssignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $kadiv->id,
            'assigned_by_name_snapshot' => $kadiv->name,
            'assigned_by_role' => 'kadiv',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(2),
            'status' => 'failed',
            'pg_score' => 50,
            'essay_score' => 60,
            'final_score' => 55,
            'attempt_count' => 3,
            'reset_count' => 1,
        ]);

        // Expired module inside Course
        $course = ELearningCourse::create(['title' => 'Event Kedaluwarsa', 'target_role' => 'fo', 'status' => 'published', 'owner_role' => 'hr']);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $divOps->id, 'is_completed' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $module->id, 'division_id' => $divOps->id, 'sort_order' => 1, 'is_mandatory' => true]);

        $expiredCourseParent = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $kadiv->id,
            'assigned_by_name_snapshot' => $kadiv->name,
            'assigned_by_role' => 'kadiv',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'due_date' => now()->subHours(2),
            'status' => 'in_progress',
        ]);

        $expiredChild = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'parent_assignment_id' => $expiredCourseParent->id,
            'parent_assignment_key' => $expiredCourseParent->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $kadiv->id,
            'assigned_by_name_snapshot' => $kadiv->name,
            'assigned_by_role' => 'kadiv',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(5),
            'due_date' => now()->subHours(2),
            'status' => 'post_test_pending',
        ]);

        $this->actingAs($fo);

        // Belajar Saya locks both failed and expired assignments
        $this->get(route('e-learning-karyawan.learn.index'))
            ->assertOk()
            ->assertSee('Kuota Percobaan Habis')
            ->assertSee('Tenggat Berakhir')
            ->assertSee($kadiv->name)
            ->assertDontSee('Lanjutkan Belajar')
            ->assertDontSee('Kerjakan Post-Test')
            ->assertDontSee('Buka Event Besar');

        // Course detail locks expired child module
        $this->get(route('e-learning-karyawan.learn.course', $expiredCourseParent))
            ->assertOk()
            ->assertSee('Tenggat Berakhir')
            ->assertSee($kadiv->name)
            ->assertDontSee('>Lanjutkan<', false);

        // Module player locks failed assignment & expired child
        $this->get(route('e-learning-karyawan.learn.module', $failedAssignment))
            ->assertOk()
            ->assertSee('Kuota Percobaan Habis')
            ->assertSee($kadiv->name)
            ->assertDontSee('Coba Lagi');

        $this->get(route('e-learning-karyawan.learn.module', $expiredChild))
            ->assertOk()
            ->assertSee('Tenggat Berakhir')
            ->assertDontSee('Mulai Post-Test');

        // Assessment Intro displays score summary + cumulative quota + locked start button
        $this->get(route('e-learning-karyawan.assessments.intro', [$failedAssignment, 'post_test']))
            ->assertOk()
            ->assertSee('50.0%')
            ->assertSee('60.0%')
            ->assertSee('55.0%')
            ->assertSee('80%')
            ->assertSee('Percobaan ke-3 dari Maks. 3')
            ->assertSee('(2 Standar + 1 Tambahan)')
            ->assertSee('Kuota Percobaan Habis')
            ->assertSee($kadiv->name)
            ->assertDontSee('Mulai Post-Test');

        // Backend start blocked on expired child
        $this->post(route('e-learning-karyawan.assessments.start', [$expiredChild, 'post_test']))
            ->assertSessionHasErrors('assessment');
    }

    public function test_bulk_tambah_percobaan_and_course_late_joiners(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 9, 0, 0, 'Asia/Makassar'));

        $divOps = Division::create(['name' => 'Operasional', 'code' => 'ops']);
        $branch = Branch::create(['name' => 'Cabang Palu', 'code' => 'PLW-BULK', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $hr = $this->makeUser('hr_ops', 'hr');
        $fo1 = $this->makeUser('fo_early', 'fo', null, $branch);
        $foOther = $this->makeUser('fo_outsider', 'fo', null, $branch);

        $module = ELearningModule::create([
            'title' => 'Modul Remedial Bulk',
            'slug' => 'modul-remedial-bulk',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'owner_division_id' => $divOps->id,
            'is_active' => true,
        ]);

        $failed1 = ELearningAssignment::create([
            'user_id' => $fo1->id,
            'participant_name_snapshot' => $fo1->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(2),
            'status' => 'failed',
            'attempt_count' => 2,
        ]);

        $failed2 = ELearningAssignment::create([
            'user_id' => $foOther->id,
            'participant_name_snapshot' => $foOther->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(2),
            'status' => 'failed',
            'attempt_count' => 2,
        ]);

        // Outsider / FO cannot trigger bulk reset
        $this->actingAs($fo1)
            ->post(route('e-learning-karyawan.assignments.bulk-reset-attempt'), [
                'assignment_ids' => [$failed1->id],
            ])->assertForbidden();

        // Monitoring renders + Tambah Percobaan individual & bulk
        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.monitoring.index'))
            ->assertOk()
            ->assertSee('+ Tambah Percobaan')
            ->assertSee('+ Tambah Percobaan Terpilih')
            ->assertSee('Detail Belajar');

        // HR executes bulk +3 Tambah Percobaan
        $this->post(route('e-learning-karyawan.assignments.bulk-reset-attempt'), [
            'assignment_ids' => [$failed1->id, $failed2->id],
            'additional_attempts' => 3,
        ])->assertRedirect();

        $this->assertDatabaseHas('e_learning_assignments', [
            'id' => $failed1->id,
            'status' => 'remedial',
            'attempt_count' => 2,
            'reset_count' => 3,
            'last_reset_by_user_id' => $hr->id,
        ]);
        $this->assertDatabaseHas('e_learning_assignments', [
            'id' => $failed2->id,
            'status' => 'remedial',
            'attempt_count' => 2,
            'reset_count' => 3,
        ]);

        // Published Event -> Late-Joiner Support
        $course = ELearningCourse::create([
            'title' => 'Event Q4 Nasional',
            'target_role' => 'fo',
            'status' => 'draft',
            'end_date' => '2026-12-20',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $divOps->id, 'is_completed' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $module->id, 'division_id' => $divOps->id, 'sort_order' => 1, 'is_mandatory' => true]);

        $this->post(route('e-learning-karyawan.courses.publish', $course))->assertRedirect();

        // New FO joins after Event already published
        $foLate = $this->makeUser('fo_late_joiner', 'fo', null, $branch);

        $this->get(route('e-learning-karyawan.courses.show', $course))
            ->assertOk()
            ->assertSee('+ Tambah Peserta Susulan')
            ->assertSee($foLate->name);

        // Unauthorized role cannot enroll late-joiners
        $this->actingAs($fo1)
            ->post(route('e-learning-karyawan.courses.late-joiners', $course), [
                'user_ids' => [$foLate->id],
            ])->assertForbidden();

        // HR enrolls late joiner with custom due date override & idempotent duplicate protection
        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.courses.late-joiners', $course), [
                'user_ids' => [$foLate->id, $fo1->id], // fo1 already enrolled -> skipped cleanly
                'due_date' => '2026-12-25',
            ])->assertRedirect(route('e-learning-karyawan.courses.show', $course))
            ->assertSessionHasNoErrors();

        $lateRoot = ELearningAssignment::where('user_id', $foLate->id)
            ->where('assignable_type', ELearningCourse::class)
            ->where('assignable_id', $course->id)
            ->firstOrFail();

        $this->assertSame('Cabang Palu', $lateRoot->participant_branch_snapshot);
        // 2026-12-25 23:59:59 WITA = 2026-12-25 22:59:59 WIB
        $this->assertSame('2026-12-25 22:59:59', $lateRoot->due_date->format('Y-m-d H:i:s'));
        $this->assertSame(1, ELearningAssignment::where('user_id', $fo1->id)->where('assignable_type', ELearningCourse::class)->count());
        $this->assertSame(1, $lateRoot->children()->count());
    }

    public function test_chronological_latest_first_sorting_and_fresh_cycle_display_after_tambah_percobaan(): void
    {
        $branch = Branch::create(['name' => 'Cabang Chrono', 'code' => 'CHR-01', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $hr = $this->makeUser('hr_chrono', 'hr');
        $fo = $this->makeUser('fo_chrono', 'fo', null, $branch);

        $olderMod = ELearningModule::create([
            'title' => 'Modul Lama Pertama',
            'slug' => 'modul-lama-1',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        $newerMod = ELearningModule::create([
            'title' => 'Modul Baru Reset',
            'slug' => 'modul-baru-reset',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        $postTest = ELearningAssessment::create([
            'module_id' => $newerMod->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 2,
            'is_active' => true,
        ]);
        ELearningQuestion::create([
            'assessment_id' => $postTest->id,
            'question_type' => 'multiple_choice',
            'question_text' => 'Prompt Chrono',
            'points' => 10,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Older assignment completed 5 days ago
        $olderAssignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $olderMod->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(10),
            'completed_at' => now()->subDays(5),
            'status' => 'passed',
            'final_score' => 90,
        ]);
        $olderAssignment->forceFill(['updated_at' => now()->subDays(5)])->saveQuietly();

        // Newer assignment granted custom +2 attempts after 2 failed attempts (status remedial, attempt_count=2, reset_count=2 -> max 4)
        $remedialAssignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $newerMod->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(8),
            'status' => 'failed',
            'pg_score' => null,
            'essay_score' => null,
            'final_score' => null,
            'attempt_count' => 2,
            'reset_count' => 0,
        ]);
        $remedialAssignment->forceFill(['updated_at' => now()->subMinutes(5)])->saveQuietly();

        ELearningAttempt::create([
            'assignment_id' => $remedialAssignment->id,
            'assessment_id' => $postTest->id,
            'attempt_number' => 1,
            'started_at' => now()->subDays(2),
            'submitted_at' => now()->subDays(2),
            'pg_score' => 0,
            'total_score' => 0,
            'status' => 'failed',
        ]);
        ELearningAttempt::create([
            'assignment_id' => $remedialAssignment->id,
            'assessment_id' => $postTest->id,
            'attempt_number' => 2,
            'started_at' => now()->subDay(),
            'submitted_at' => now()->subDay(),
            'pg_score' => 0,
            'total_score' => 0,
            'status' => 'failed',
        ]);

        // HR grants custom +2 attempts -> cumulative attempt_count=2, reset_count=2, effective max=4
        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.assignments.reset-attempt', $remedialAssignment), [
                'additional_attempts' => 2,
            ])->assertRedirect();

        $this->assertDatabaseHas('e_learning_assignments', [
            'id' => $remedialAssignment->id,
            'status' => 'remedial',
            'attempt_count' => 2,
            'reset_count' => 2,
        ]);

        // Intro shows cumulative progress (2 dari Maks. 4), breakdown badge (2 Standar + 2 Tambahan), and dash when scores are null
        $this->actingAs($fo)
            ->get(route('e-learning-karyawan.assessments.intro', [$remedialAssignment, 'post_test']))
            ->assertOk()
            ->assertSee('Percobaan ke-2 dari Maks. 4')
            ->assertSee('(2 Standar + 2 Tambahan)')
            ->assertSee('Mulai Post-Test')
            ->assertDontSee('0.0%');

        // Profile sorts latest assignment first, latest attempt first (#2 before #1), and displays cumulative quota + extra breakdown
        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.monitoring.profile', $fo))
            ->assertOk()
            ->assertSeeInOrder(['Modul Baru Reset', 'Modul Lama Pertama'])
            ->assertSeeInOrder(['Attempt #2', 'Attempt #1'])
            ->assertSee('+2 Tambahan')
            ->assertSee('Percobaan: 2 / 4')
            ->assertSee('(2 Standar + 2 Tambahan)')
            ->assertSee('Total Riwayat Attempt: 2');
    }

    public function test_remedial_result_hides_exhausted_message_and_profile_groups_courses_with_filters(): void
    {
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'ops-grp']);
        $divFin = Division::create(['name' => 'Keuangan', 'code' => 'fin-grp']);
        $branch = Branch::create(['name' => 'Cabang Palu Group', 'code' => 'PLW-GRP', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $hr = $this->makeUser('hr_group', 'hr');
        $fo = $this->makeUser('fo_group', 'fo', null, $branch);

        $modOps = ELearningModule::create([
            'title' => 'Modul Operasional Event',
            'slug' => 'modul-operasional-event',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'owner_division_id' => $divOps->id,
            'is_active' => true,
        ]);
        $postTest = ELearningAssessment::create([
            'module_id' => $modOps->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 3,
            'is_active' => true,
        ]);
        $q1 = ELearningQuestion::create([
            'assessment_id' => $postTest->id,
            'question_type' => 'multiple_choice',
            'question_text' => 'Pilih jawaban benar',
            'points' => 10,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $wrongOpt = ELearningQuestionOption::create([
            'question_id' => $q1->id,
            'option_text' => 'Salah',
            'is_correct' => false,
            'sort_order' => 1,
        ]);
        ELearningQuestionOption::create([
            'question_id' => $q1->id,
            'option_text' => 'Benar',
            'is_correct' => true,
            'sort_order' => 2,
        ]);

        $modFin = ELearningModule::create([
            'title' => 'Modul Keuangan Event',
            'slug' => 'modul-keuangan-event',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'owner_division_id' => $divFin->id,
            'is_active' => true,
        ]);
        $modStandalone = ELearningModule::create([
            'title' => 'Modul Mandiri Tambahan',
            'slug' => 'modul-mandiri-tambahan',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'owner_division_id' => $divOps->id,
            'is_active' => true,
        ]);

        $course = ELearningCourse::create([
            'title' => 'Event Program Lintas Divisi',
            'target_role' => 'fo',
            'owner_role' => 'hr',
            'status' => 'published',
        ]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $divOps->id, 'is_completed' => true]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $divFin->id, 'is_completed' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $modOps->id, 'division_id' => $divOps->id, 'sort_order' => 1, 'is_mandatory' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $modFin->id, 'division_id' => $divFin->id, 'sort_order' => 2, 'is_mandatory' => true]);

        $courseAssignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(2),
            'status' => 'in_progress',
        ]);
        $childOps = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'parent_assignment_id' => $courseAssignment->id,
            'parent_assignment_key' => $courseAssignment->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $modOps->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(2),
            'status' => 'post_test_pending',
        ]);
        ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'parent_assignment_id' => $courseAssignment->id,
            'parent_assignment_key' => $courseAssignment->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $modFin->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(2),
            'completed_at' => now()->subDay(),
            'final_score' => 92,
            'status' => 'passed',
        ]);
        ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $modStandalone->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDay(),
            'status' => 'in_progress',
        ]);

        // Learner submits 1st failed attempt on post-test with max_attempts = 3 -> assignment is remedial, not failed!
        $this->actingAs($fo)->post(route('e-learning-karyawan.assessments.start', [$childOps, 'post_test']))->assertRedirect();
        $attempt = ELearningAttempt::where('assignment_id', $childOps->id)->latest('id')->firstOrFail();

        $this->postJson(route('e-learning-karyawan.assessments.save', [$attempt, $q1]), [
            'question_id' => $q1->id,
            'selected_option_id' => $wrongOpt->id,
        ])->assertOk();

        $this->post(route('e-learning-karyawan.assessments.submit', $attempt))
            ->assertRedirect(route('e-learning-karyawan.assessments.result', $attempt));

        $this->get(route('e-learning-karyawan.assessments.result', $attempt))
            ->assertOk()
            ->assertSee('Hasil Percobaan #1')
            ->assertSee('Total Terpakai: 1 dari Maks. 3')
            ->assertSee('Coba Post-Test Lagi')
            ->assertDontSee('Kuota percobaan telah habis')
            ->assertDontSee('Kuota Percobaan Habis');

        // Monitoring Profile renders grouped Event Besar card + division filter options + chronological toggle + standalone section
        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.monitoring.profile', $fo))
            ->assertOk()
            ->assertSee('Kelompokkan per Event Besar')
            ->assertSee('Semua Kronologis')
            ->assertSee('Event Program Lintas Divisi')
            ->assertSee('Progres Modul Event: 1/2 Lulus (50%)')
            ->assertSee('Modul Operasional Event')
            ->assertSee('Modul Keuangan Event')
            ->assertSee('Modul Satuan')
            ->assertSee('Modul Mandiri Tambahan')
            ->assertSee('Operasional')
            ->assertSee('Keuangan');
    }
}
