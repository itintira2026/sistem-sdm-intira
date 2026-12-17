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
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase6ALearnerReviewAndLayoutTest extends TestCase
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

    private function makeUser(string $username, string $role = 'fo', ?Branch $branch = null): User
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

    private function makeModule(string $title, ?Division $division = null): ELearningModule
    {
        return ELearningModule::create([
            'title' => $title,
            'slug' => strtolower(str_replace(' ', '-', $title)).'-'.random_int(1, 999999),
            'content_type' => 'assessment_only',
            'division_id' => $division?->id,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
    }

    private function makeAssignment(User $user, ELearningModule $module, string $status, ?Branch $branch = null, array $extra = []): ELearningAssignment
    {
        return ELearningAssignment::create(array_merge([
            'user_id' => $user->id,
            'participant_name_snapshot' => $user->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch?->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch?->id,
            'assigned_at' => now()->subDays(2),
            'status' => $status,
        ], $extra));
    }

    public function test_passed_assignment_past_due_date_never_displays_terlambat_on_learn_index(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Makassar')->setTimezone(config('app.timezone')));
        $branch = Branch::create(['name' => 'Cabang Palu', 'code' => 'PLW-6A1', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $fo = $this->makeUser('fo_passed_6a', 'fo', $branch);
        $passedModule = $this->makeModule('Modul Lulus Tepat');

        $this->makeAssignment($fo, $passedModule, 'passed', $branch, [
            'due_date' => now()->subDays(3),
            'completed_at' => now()->subDays(4),
            'final_score' => 95,
        ]);

        $response = $this->actingAs($fo)->get(route('e-learning-karyawan.learn.index'));
        $response->assertOk()
            ->assertSee('Modul Lulus Tepat')
            ->assertSee('Arsip Selesai (Lulus) &amp; Berakhir', false)
            ->assertSee('Lulus')
            ->assertDontSee('bg-rose-50 text-rose-700">Terlambat', false);

        // Verify the card itself does not render a "Terlambat" status badge
        $html = $response->getContent();
        $this->assertStringContainsString('Modul Lulus Tepat', $html);
        $this->assertSame(0, preg_match('/<span[^>]*>\s*Terlambat\s*<\/span>/', $html));
    }

    public function test_belajar_saya_renders_three_zones_under_review_and_mobile_sticky_bar(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Makassar')->setTimezone(config('app.timezone')));
        $div = Division::create(['name' => 'Operasional', 'code' => 'ops-6a']);
        $branch = Branch::create(['name' => 'Cabang Makassar', 'code' => 'MKS-6A', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $fo = $this->makeUser('fo_zones', 'fo', $branch);

        $activeMod = $this->makeModule('Modul Aktif Hari Ini', $div);
        $reviewMod = $this->makeModule('Modul Esai Menunggu Koreksi', $div);
        $passedMod = $this->makeModule('Modul Arsip Lulus', $div);

        // Zone 1: Active in_progress due today at 23:59 WITA
        $dueTodayWita = app(\App\Services\ELearning\TimezoneResolverService::class)
            ->parseDueDateInBranch('2026-12-15 23:59:00', 'Asia/Makassar');
        $this->makeAssignment($fo, $activeMod, 'in_progress', $branch, [
            'due_date' => $dueTodayWita,
        ]);

        // Zone 2: Waiting essay review
        $reviewAssignment = $this->makeAssignment($fo, $reviewMod, 'waiting_essay_review', $branch, [
            'pg_score' => 80,
        ]);
        $reviewAssessment = ELearningAssessment::create([
            'module_id' => $reviewMod->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 2,
            'is_active' => true,
        ]);
        $reviewAttempt = ELearningAttempt::create([
            'assignment_id' => $reviewAssignment->id,
            'assessment_id' => $reviewAssessment->id,
            'attempt_number' => 1,
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
            'pg_score' => 80,
            'status' => 'waiting_review',
        ]);

        // Zone 3: Passed archive
        $this->makeAssignment($fo, $passedMod, 'passed', $branch, [
            'completed_at' => now()->subDay(),
            'final_score' => 92,
        ]);

        $this->actingAs($fo)->get(route('e-learning-karyawan.learn.index'))
            ->assertOk()
            ->assertSee('Sorotan Tugas Aktif &amp; Terbaru', false)
            ->assertSee('Modul Aktif Hari Ini')
            ->assertSee('Berakhir hari ini pukul 23:59 WITA')
            ->assertSee('Menunggu Koreksi (Under Review)')
            ->assertSee('Modul Esai Menunggu Koreksi')
            ->assertSee('80.0%')
            ->assertSee(route('e-learning-karyawan.learn.attempt-review', $reviewAttempt), false)
            ->assertSee('Arsip Selesai (Lulus) &amp; Berakhir', false)
            ->assertSee('Modul Arsip Lulus')
            ->assertSee('id="mobile-sticky-thumb-bar"', false)
            ->assertSee('Lanjutkan')
            ->assertSeeInOrder([
                'Sorotan Tugas Aktif',
                'Menunggu Koreksi (Under Review)',
                'Arsip Selesai (Lulus)',
            ]);

        // Result & Certificates pages also show Under Review and Lihat Jawaban Saya
        $this->get(route('e-learning-karyawan.assessments.result', $reviewAttempt))
            ->assertOk()
            ->assertSee('Menunggu Koreksi (Under Review)')
            ->assertSee('Lihat Jawaban Saya')
            ->assertSee(route('e-learning-karyawan.learn.attempt-review', $reviewAttempt), false);

        $this->get(route('e-learning-karyawan.certificates.index'))
            ->assertOk()
            ->assertSee('Menunggu Koreksi (Under Review)')
            ->assertSee('Lihat Jawaban Saya')
            ->assertSee(route('e-learning-karyawan.learn.attempt-review', $reviewAttempt), false);
    }

    public function test_learner_attempt_review_enforces_ownership_and_anti_answer_leak_rules(): void
    {
        $branch = Branch::create(['name' => 'Cabang Kendari', 'code' => 'KDI-6A', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $fo = $this->makeUser('fo_reviewer', 'fo', $branch);
        $outsider = $this->makeUser('fo_outsider_6a', 'fo', $branch);

        $module = $this->makeModule('Modul Anti Leak');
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
            'question_text' => 'Apa warna standar dokumen resmi?',
            'points' => 50,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $wrongOption = ELearningQuestionOption::create([
            'question_id' => $mcq->id,
            'option_text' => 'Opsi Salah Merah',
            'is_correct' => false,
            'sort_order' => 1,
        ]);
        $correctOption = ELearningQuestionOption::create([
            'question_id' => $mcq->id,
            'option_text' => 'Opsi Benar Hijau',
            'is_correct' => true,
            'sort_order' => 2,
        ]);

        $essay = ELearningQuestion::create([
            'assessment_id' => $assessment->id,
            'question_type' => 'essay',
            'question_text' => 'Jelaskan prosedur verifikasi cabang.',
            'points' => 30,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $fileQ = ELearningQuestion::create([
            'assessment_id' => $assessment->id,
            'question_type' => 'file_upload',
            'question_text' => 'Unggah laporan contoh.',
            'points' => 20,
            'sort_order' => 3,
            'is_active' => true,
        ]);

        Storage::disk('local')->put('e-learning/answers/sample-6a.pdf', 'pdf-content');

        $assignment = $this->makeAssignment($fo, $module, 'remedial', $branch, [
            'attempt_count' => 1,
            'pg_score' => 0,
        ]);

        $attempt = ELearningAttempt::create([
            'assignment_id' => $assignment->id,
            'assessment_id' => $assessment->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinutes(10),
            'pg_score' => 0,
            'total_score' => 0,
            'status' => 'failed',
        ]);

        ELearningAttemptAnswer::create([
            'attempt_id' => $attempt->id,
            'question_id' => $mcq->id,
            'selected_option_id' => $wrongOption->id,
            'earned_points' => 0,
        ]);
        ELearningAttemptAnswer::create([
            'attempt_id' => $attempt->id,
            'question_id' => $essay->id,
            'essay_answer' => 'Verifikasi dilakukan dua tahap oleh petugas.',
            'earned_points' => 25,
            'grader_note' => 'Sudah cukup baik, tambahkan detail waktu.',
        ]);
        $fileAnswer = ELearningAttemptAnswer::create([
            'attempt_id' => $attempt->id,
            'question_id' => $fileQ->id,
            'file_path' => 'e-learning/answers/sample-6a.pdf',
            'earned_points' => 20,
        ]);

        // Outsider is blocked (403)
        $this->actingAs($outsider)
            ->get(route('e-learning-karyawan.learn.attempt-review', $attempt))
            ->assertForbidden();
        $this->actingAs($outsider)
            ->get(route('e-learning-karyawan.learn.attempt-answer-file', [$attempt, $fileAnswer]))
            ->assertForbidden();

        // While status === 'remedial', learner sees their answers & grader note, but correct MCQ key is HIDDEN
        $this->actingAs($fo)
            ->get(route('e-learning-karyawan.learn.attempt-review', $attempt))
            ->assertOk()
            ->assertSee('Apa warna standar dokumen resmi?')
            ->assertSee('Opsi Salah Merah')
            ->assertSee('Jawaban Anda')
            ->assertSee('Verifikasi dilakukan dua tahap oleh petugas.')
            ->assertSee('Sudah cukup baik, tambahkan detail waktu.')
            ->assertSee('sample-6a.pdf')
            ->assertSee('Kunci jawaban disembunyikan selama masih dalam proses / remedial')
            ->assertDontSee('Kunci Jawaban');

        // Learner can download their own uploaded answer file
        $this->actingAs($fo)
            ->get(route('e-learning-karyawan.learn.attempt-answer-file', [$attempt, $fileAnswer]))
            ->assertOk();

        // When status === 'waiting_essay_review', correct MCQ key remains HIDDEN
        $assignment->update(['status' => 'waiting_essay_review']);
        $this->actingAs($fo)
            ->get(route('e-learning-karyawan.learn.attempt-review', $attempt))
            ->assertOk()
            ->assertDontSee('Kunci Jawaban');

        // Once status === 'passed', Kunci Jawaban becomes visible
        $assignment->update(['status' => 'passed', 'final_score' => 90]);
        $this->actingAs($fo)
            ->get(route('e-learning-karyawan.learn.attempt-review', $attempt))
            ->assertOk()
            ->assertSee('Opsi Benar Hijau')
            ->assertSee('Kunci Jawaban');

        // Once status === 'failed' (quota exhausted), Kunci Jawaban is also visible
        $assignment->update(['status' => 'failed']);
        $this->actingAs($fo)
            ->get(route('e-learning-karyawan.learn.attempt-review', $attempt))
            ->assertOk()
            ->assertSee('Opsi Benar Hijau')
            ->assertSee('Kunci Jawaban');
    }
}
