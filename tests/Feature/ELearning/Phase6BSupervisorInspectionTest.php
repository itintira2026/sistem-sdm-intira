<?php

namespace Tests\Feature\ELearning;

use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningAttempt;
use App\Models\ELearning\ELearningAttemptAnswer;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseDivision;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase6BSupervisorInspectionTest extends TestCase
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

    private function makeUser(string $username, string $role, ?Branch $branch = null, bool $isManager = false): User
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
            $user->branches()->attach($branch->id, ['is_manager' => $isManager, 'is_active' => true]);
        }

        return $user;
    }

    private function makeModule(string $title, ?Division $division = null): ELearningModule
    {
        return ELearningModule::create([
            'title' => $title,
            'slug' => strtolower(str_replace(' ', '-', $title)).'-'.random_int(1, 999999),
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'division_id' => $division?->id,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
    }

    private function makeAssignment(User $target, ELearningModule $module, string $status, Branch $branch, User $assigner, array $extra = []): ELearningAssignment
    {
        return ELearningAssignment::create(array_merge([
            'user_id' => $target->id,
            'participant_name_snapshot' => $target->name,
            'participant_role_snapshot' => $target->getRoleNames()->first() ?? 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_user_id' => $assigner->id,
            'assigned_by_name_snapshot' => $assigner->name,
            'assigned_by_role' => $assigner->getRoleNames()->first() ?? 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDays(2),
            'due_date' => now()->addDays(3),
            'status' => $status,
        ], $extra));
    }

    public function test_assignment_batch_detail_displays_six_kpis_quick_actions_and_respects_korwil_scope(): void
    {
        $branchA = Branch::create(['name' => 'Cabang Alpha', 'code' => 'ALP-6B', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'Cabang Beta', 'code' => 'BET-6B', 'timezone' => 'Asia/Makassar', 'is_active' => true]);

        $hr = $this->makeUser('hr_batch', 'hr');
        $korwilA = $this->makeUser('korwil_alpha', 'korwil', $branchA);
        $korwilB = $this->makeUser('korwil_beta', 'korwil', $branchB);

        $foA1 = $this->makeUser('fo_alpha_one', 'fo', $branchA);
        $foA2 = $this->makeUser('fo_alpha_two', 'fo', $branchA);
        $foA3 = $this->makeUser('fo_alpha_three', 'fo', $branchA);
        $foB1 = $this->makeUser('fo_beta_one', 'fo', $branchB);

        $module = $this->makeModule('Modul Batch Inspeksi');
        $postTest = ELearningAssessment::create([
            'module_id' => $module->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 2,
            'is_active' => true,
        ]);

        // Korwil A assigns to Branch A FOs: 1 passed, 1 waiting_essay_review, 1 failed
        $aPassed = $this->makeAssignment($foA1, $module, 'passed', $branchA, $korwilA, ['final_score' => 90]);
        $aReview = $this->makeAssignment($foA2, $module, 'waiting_essay_review', $branchA, $korwilA, ['pg_score' => 80]);
        $aFailed = $this->makeAssignment($foA3, $module, 'failed', $branchA, $korwilA, ['attempt_count' => 2, 'final_score' => 40]);

        $reviewAttempt = ELearningAttempt::create([
            'assignment_id' => $aReview->id,
            'assessment_id' => $postTest->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinutes(10),
            'pg_score' => 80,
            'status' => 'waiting_review',
        ]);

        // Korwil B assigns same module in Branch B (separate batch / out of Korwil A scope)
        $bUnstarted = $this->makeAssignment($foB1, $module, 'assigned', $branchB, $korwilB);

        // Assignments index links to batch detail
        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.assignments.index'))
            ->assertOk()
            ->assertSee(route('e-learning-karyawan.assignments.show', $aPassed), false);

        // Korwil A views their batch detail: sees 3 Branch A FOs + quick actions, never Branch B FO
        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.assignments.show', $aPassed))
            ->assertOk()
            ->assertSee('Modul Batch Inspeksi')
            ->assertSee('Total Peserta')
            ->assertSee('Belum Mulai')
            ->assertSee('Sedang Belajar')
            ->assertSee('Under Review')
            ->assertSee('Lulus')
            ->assertSee('Gagal')
            ->assertSee('Fo Alpha One')
            ->assertSee('Fo Alpha Two')
            ->assertSee('Fo Alpha Three')
            ->assertDontSee('Fo Beta One')
            ->assertSee('Lihat Jawaban')
            ->assertSee(route('e-learning-karyawan.monitoring.attempt', $reviewAttempt), false)
            ->assertSee('Koreksi Esai')
            ->assertSee(route('e-learning-karyawan.grading.show', $reviewAttempt), false)
            ->assertSee('+ Tambah Percobaan');

        // Korwil A is forbidden from viewing Korwil B's batch
        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.assignments.show', $bUnstarted))
            ->assertForbidden();

        // FO is forbidden from batch detail
        $this->actingAs($foA1)
            ->get(route('e-learning-karyawan.assignments.show', $aPassed))
            ->assertForbidden();

        // Published Course context shows + Tambah Peserta Susulan for HR
        $div = Division::create(['name' => 'Operasional', 'code' => 'ops-6b']);
        $course = ELearningCourse::create([
            'title' => 'Event Batch 6B',
            'target_role' => 'fo',
            'status' => 'published',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $div->id, 'is_completed' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $module->id, 'division_id' => $div->id, 'sort_order' => 1, 'is_mandatory' => true]);

        $courseParent = ELearningAssignment::create([
            'user_id' => $foA1->id,
            'participant_name_snapshot' => $foA1->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branchA->name,
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branchA->id,
            'assigned_at' => now()->subDay(),
            'status' => 'assigned',
        ]);

        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.assignments.show', $courseParent))
            ->assertOk()
            ->assertSee('+ Tambah Peserta Susulan')
            ->assertSee('Batalkan');
    }

    public function test_supervisor_attempt_inspection_enforces_rbac_and_renders_watch_logs_and_full_answers(): void
    {
        $branchA = Branch::create(['name' => 'Cabang Inspect A', 'code' => 'INS-A', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'Cabang Inspect B', 'code' => 'INS-B', 'timezone' => 'Asia/Makassar', 'is_active' => true]);

        $hr = $this->makeUser('hr_inspect', 'hr');
        $finance = $this->makeUser('finance_inspect', 'finance');
        $korwilA = $this->makeUser('korwil_ins_a', 'korwil', $branchA);
        $korwilB = $this->makeUser('korwil_ins_b', 'korwil', $branchB);
        $amA = $this->makeUser('am_ins_a', 'manager', $branchA, true);
        $amB = $this->makeUser('am_ins_b', 'manager', $branchB, true);

        $foA = $this->makeUser('fo_ins_a', 'fo', $branchA);
        $foB = $this->makeUser('fo_ins_b', 'fo', $branchB);

        $module = $this->makeModule('Modul Inspeksi Lengkap');
        $assessment = ELearningAssessment::create([
            'module_id' => $module->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 2,
            'is_active' => true,
        ]);

        $mcq = ELearningQuestion::create([
            'assessment_id' => $assessment->id,
            'question_type' => 'multiple_choice',
            'question_text' => 'Apa prinsip utama pelayanan FO?',
            'points' => 40,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $wrongOpt = ELearningQuestionOption::create([
            'question_id' => $mcq->id,
            'option_text' => 'Menunda antrean nasabah',
            'is_correct' => false,
            'sort_order' => 1,
        ]);
        ELearningQuestionOption::create([
            'question_id' => $mcq->id,
            'option_text' => 'Cepat, tepat, dan ramah',
            'is_correct' => true,
            'sort_order' => 2,
        ]);

        $essay = ELearningQuestion::create([
            'assessment_id' => $assessment->id,
            'question_type' => 'essay',
            'question_text' => 'Tuliskan langkah penanganan komplain.',
            'points' => 40,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $fileQ = ELearningQuestion::create([
            'assessment_id' => $assessment->id,
            'question_type' => 'file_upload',
            'question_text' => 'Unggah berita acara simulasi.',
            'points' => 20,
            'sort_order' => 3,
            'is_active' => true,
        ]);

        Storage::disk('local')->put('e-learning/answers/berita-acara-6b.pdf', 'pdf-bytes');

        $assignmentA = $this->makeAssignment($foA, $module, 'passed', $branchA, $hr, [
            'pg_score' => 0,
            'essay_score' => 90,
            'final_score' => 85,
        ]);
        $assignmentA->watchLogs()->create([
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subHours(2)->addMinutes(12)->addSeconds(30),
            'duration_seconds' => 750, // 00:12:30
            'is_completed_session' => true,
        ]);

        $attemptA = ELearningAttempt::create([
            'assignment_id' => $assignmentA->id,
            'assessment_id' => $assessment->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(45),
            'submitted_at' => now()->subMinutes(30), // 00:15:00
            'pg_score' => 0,
            'essay_score' => 90,
            'total_score' => 85,
            'status' => 'passed',
            'graded_by_user_id' => $hr->id,
            'graded_at' => now()->subMinutes(10),
        ]);

        ELearningAttemptAnswer::create([
            'attempt_id' => $attemptA->id,
            'question_id' => $mcq->id,
            'selected_option_id' => $wrongOpt->id,
            'earned_points' => 0,
        ]);
        ELearningAttemptAnswer::create([
            'attempt_id' => $attemptA->id,
            'question_id' => $essay->id,
            'essay_answer' => 'Dengarkan keluhan dengan empati lalu eskalasi sesuai SLA.',
            'earned_points' => 36,
            'grader_note' => 'Jawaban sangat terstruktur.',
        ]);
        $fileAnswerA = ELearningAttemptAnswer::create([
            'attempt_id' => $attemptA->id,
            'question_id' => $fileQ->id,
            'file_path' => 'e-learning/answers/berita-acara-6b.pdf',
            'earned_points' => 18,
        ]);

        $assignmentB = $this->makeAssignment($foB, $module, 'passed', $branchB, $hr);
        $attemptB = ELearningAttempt::create([
            'assignment_id' => $assignmentB->id,
            'assessment_id' => $assessment->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinutes(10),
            'status' => 'passed',
        ]);

        // Employee profile links to Lihat Jawaban
        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.monitoring.profile', $foA))
            ->assertOk()
            ->assertSee('Lihat Jawaban')
            ->assertSee(route('e-learning-karyawan.monitoring.attempt', $attemptA), false);

        // Korwil A can inspect Branch A FO attempt with full watch log, duration, answer key, essay, grader note, and file link
        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.monitoring.attempt', $attemptA))
            ->assertOk()
            ->assertSee('Fo Ins A')
            ->assertSee('Percobaan #1')
            ->assertSee('00:12:30')
            ->assertSee('00:15:00')
            ->assertSee('Menunda antrean nasabah')
            ->assertSee('Pilihan Peserta')
            ->assertSee('Cepat, tepat, dan ramah')
            ->assertSee('Kunci Jawaban')
            ->assertSee('Dengarkan keluhan dengan empati lalu eskalasi sesuai SLA.')
            ->assertSee('Jawaban sangat terstruktur.')
            ->assertSee('berita-acara-6b.pdf');

        // Korwil A can download uploaded file for Branch A FO, blocked from Branch B FO
        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.monitoring.answer-file', $fileAnswerA))
            ->assertOk();
        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.monitoring.attempt', $attemptB))
            ->assertForbidden();

        // Korwil B blocked from Branch A FO
        $this->actingAs($korwilB)
            ->get(route('e-learning-karyawan.monitoring.attempt', $attemptA))
            ->assertForbidden();

        // AM A can inspect Branch A FO, blocked from Branch B FO
        $this->actingAs($amA)
            ->get(route('e-learning-karyawan.monitoring.attempt', $attemptA))
            ->assertOk();
        $this->actingAs($amB)
            ->get(route('e-learning-karyawan.monitoring.attempt', $attemptA))
            ->assertForbidden();

        // HO read-only role (Finance) can inspect globally
        $this->actingAs($finance)
            ->get(route('e-learning-karyawan.monitoring.attempt', $attemptB))
            ->assertOk();

        // Learner (FO) is blocked from supervisor inspection endpoint
        $this->actingAs($foA)
            ->get(route('e-learning-karyawan.monitoring.attempt', $attemptA))
            ->assertForbidden();
    }
}
