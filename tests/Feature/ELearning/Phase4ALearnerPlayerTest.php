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
use App\Models\ELearning\ELearningWatchLog;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase4ALearnerPlayerTest extends TestCase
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

        Schema::create('branches', function (Blueprint $table) {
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

        Schema::create('branch_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_manager')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach ([
            '2026_12_03_000001_create_e_learning_modules_table.php',
            '2026_12_03_000002_create_e_learning_courses_table.php',
            '2026_12_03_000003_create_e_learning_course_divisions_table.php',
            '2026_12_03_000004_create_e_learning_course_items_table.php',
            '2026_12_03_000005_create_e_learning_assessments_table.php',
            '2026_12_03_000006_create_e_learning_questions_table.php',
            '2026_12_03_000007_create_e_learning_question_options_table.php',
            '2026_12_03_000008_create_e_learning_assignments_table.php',
            '2026_12_03_000009_create_e_learning_attempts_table.php',
            '2026_12_03_000010_create_e_learning_attempt_answers_table.php',
            '2026_12_03_000011_create_e_learning_watch_logs_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        (require database_path('migrations/2026_12_05_000001_add_best_post_test_score_to_e_learning_assignments_table.php'))->up();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (ELearningPermissionService::ALL_ROLES as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }
    }

    private function createUser(string $username, string $role = 'fo', ?Branch $branch = null): User
    {
        $user = User::create([
            'name' => ucfirst(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        if ($branch !== null) {
            $user->branches()->attach($branch->id, ['is_manager' => false, 'is_active' => true]);
        }

        return $user;
    }

    private function createModuleAssignment(User $learner, ELearningModule $module, ?Branch $branch = null, string $status = 'assigned', ?ELearningAssignment $parent = null, int $sequence = 1): ELearningAssignment
    {
        return ELearningAssignment::create([
            'user_id' => $learner->id,
            'participant_name_snapshot' => $learner->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch?->name,
            'parent_assignment_id' => $parent?->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => $sequence,
            'module_version' => $module->version ?? 1,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch?->id,
            'assigned_at' => now()->subHour(),
            'status' => $status,
        ]);
    }

    public function test_youtube_heartbeat_anti_skip_watch_logs_and_replay_count(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 9, 0, 0, 'Asia/Makassar'));

        $branch = Branch::create(['name' => 'Cabang Makassar', 'code' => 'MKS-4A', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $fo = $this->createUser('fo_yt', 'fo', $branch);
        $otherFo = $this->createUser('fo_other', 'fo', $branch);

        $ytModule = ELearningModule::create([
            'title' => 'Video SOP Anti-Skip',
            'slug' => 'video-sop-anti-skip',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'min_duration_seconds' => 60,
            'youtube_duration_seconds' => 60,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        // Active post-test exists -> completion should transition to post_test_pending
        $postTest = ELearningAssessment::create([
            'module_id' => $ytModule->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 3,
            'is_active' => true,
        ]);
        ELearningQuestion::create([
            'assessment_id' => $postTest->id,
            'question_type' => 'multiple_choice',
            'question_text' => 'Pertanyaan tes video',
            'points' => 10,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $assignment = $this->createModuleAssignment($fo, $ytModule, $branch);

        // Another user gets 403
        $this->actingAs($otherFo)
            ->get(route('e-learning-karyawan.learn.module', $assignment))
            ->assertForbidden();

        // Learner opens module -> transitions assigned -> in_progress, hides watch percentage, renders 16:9 protected nocookie player
        $this->actingAs($fo)
            ->get(route('e-learning-karyawan.learn.module', $assignment))
            ->assertOk()
            ->assertSee('elearning-ui')
            ->assertSee('el-youtube-container w-full aspect-video', false)
            ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?controls=0&amp;rel=0&amp;modestbranding=1&amp;iv_load_policy=3&amp;disablekb=1&amp;playsinline=1', false)
            ->assertSee('id="yt-click-shield"', false)
            ->assertSee('id="yt-curtain-overlay"', false)
            ->assertSee('Lanjutkan Menonton')
            ->assertSee('Putar Video')
            ->assertSee('Mundur 10 Detik')
            ->assertSee('id="yt-mute-btn"', false)
            ->assertSee('id="yt-fullscreen-btn"', false)
            ->assertSee('id="yt-participant-watermark"', false)
            ->assertSee($fo->name)
            ->assertSee('FO • Cabang Makassar')
            ->assertSee('03/12/2026 09:00 WITA')
            ->assertSee('Video dijeda otomatis karena layar tidak aktif')
            ->assertSee("document.addEventListener('visibilitychange'", false)
            ->assertSee("window.addEventListener('blur'", false)
            ->assertSee('maxWatchedSeconds + 5', false)
            ->assertSee('Tonton video hingga selesai untuk melanjutkan')
            ->assertDontSee('% watched');

        $assignment->refresh();
        $this->assertSame('in_progress', $assignment->status);
        $this->assertNotNull($assignment->material_opened_at);

        // Premature completion rejected
        $this->post(route('e-learning-karyawan.learn.complete', $assignment))
            ->assertSessionHasErrors('content');

        // Bogus forward time jump (120s when 0s elapsed) rejected with 422
        $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'current_time' => 120,
        ])->assertStatus(422);
        $this->assertSame(0, ELearningWatchLog::count());

        // Session 1: incomplete refresh before completion (must NOT count as replay)
        $this->travel(10)->seconds();
        $hbRefresh = $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'current_time' => 10,
            'ended' => false,
        ])->assertOk()->json();
        $this->assertSame(0, $assignment->fresh()->replay_count);

        // Bogus jump inside existing session also rejected
        $this->travel(2)->seconds();
        $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'watch_log_id' => $hbRefresh['watch_log_id'],
            'current_time' => 58,
        ])->assertStatus(422);

        // Session 2: valid full completion
        $this->travel(25)->seconds();
        $hb2 = $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'current_time' => 35,
            'ended' => false,
        ])->assertOk()->json();

        $this->travel(25)->seconds();
        $hb2End = $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'watch_log_id' => $hb2['watch_log_id'],
            'current_time' => 60,
            'ended' => true,
        ])->assertOk()->json();

        $this->assertTrue($hb2End['is_completed_session']);
        $this->assertSame(60, $hb2End['max_watched_seconds']);
        $this->assertSame(0, $assignment->fresh()->replay_count);

        // Complete material -> moves to post_test_pending
        $this->post(route('e-learning-karyawan.learn.complete', $assignment))
            ->assertRedirect(route('e-learning-karyawan.learn.module', $assignment));

        $this->assertSame('post_test_pending', $assignment->fresh()->status);

        // Replay count is completed sessions after the first; session 3 is incomplete.
        $this->travel(15)->seconds();
        $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'current_time' => 5,
            'ended' => false,
        ])->assertOk();

        $this->assertSame(0, $assignment->fresh()->replay_count);
    }

    public function test_pdf_canva_zoom_passcode_and_deactivated_module_access(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 10, 0, 0, 'Asia/Makassar'));

        $branch = Branch::create(['name' => 'Cabang Palu', 'code' => 'PLW-01', 'timezone' => 'WITA', 'is_active' => true]);
        $fo = $this->createUser('fo_media', 'fo', $branch);

        Storage::disk('local')->put('e-learning/modules/legacy-v1.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n");

        // Deactivated cloned module (is_active = false) MUST remain accessible via existing assignment!
        $deactivatedPdfModule = ELearningModule::create([
            'title' => 'PDF Cloned Inactive',
            'slug' => 'pdf-cloned-inactive',
            'content_type' => 'pdf',
            'file_path' => 'e-learning/modules/legacy-v1.pdf',
            'min_duration_seconds' => 30,
            'owner_role' => 'hr',
            'is_active' => false,
        ]);

        $pdfAssignment = $this->createModuleAssignment($fo, $deactivatedPdfModule, $branch);

        $this->actingAs($fo);

        // Learner opens deactivated PDF module cleanly & streams private PDF
        $this->get(route('e-learning-karyawan.learn.module', $pdfAssignment))->assertOk();
        $this->get(route('e-learning-karyawan.learn.pdf', $pdfAssignment))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Premature completion before 30s fails
        $this->travel(10)->seconds();
        $this->post(route('e-learning-karyawan.learn.complete', $pdfAssignment))
            ->assertSessionHasErrors('content');

        // After 30s elapsed -> passes directly (no active post-test) with certificate code
        $this->travel(25)->seconds();
        $this->post(route('e-learning-karyawan.learn.complete', $pdfAssignment))
            ->assertRedirect();

        $pdfAssignment->refresh();
        $this->assertSame('passed', $pdfAssignment->status);
        $this->assertStringStartsWith('CERT-INTIRA-', (string) $pdfAssignment->certificate_code);

        // Zoom passcode & duration enforcement
        $zoomModule = ELearningModule::create([
            'title' => 'Zoom Live Training',
            'slug' => 'zoom-live-training',
            'content_type' => 'zoom',
            'content_url' => 'https://zoom.us/j/123456',
            'zoom_passcode' => 'INTIRA-OK',
            'min_duration_seconds' => 20,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $zoomAssignment = $this->createModuleAssignment($fo, $zoomModule, $branch);
        $this->get(route('e-learning-karyawan.learn.module', $zoomAssignment))->assertOk();

        // Premature fails
        $this->post(route('e-learning-karyawan.learn.complete', $zoomAssignment), [
            'zoom_passcode' => 'INTIRA-OK',
        ])->assertSessionHasErrors('content');

        // Invalid or missing passcode fails after duration met
        $this->travel(25)->seconds();
        $this->post(route('e-learning-karyawan.learn.complete', $zoomAssignment), [
            'zoom_passcode' => 'SALAH',
        ])->assertSessionHasErrors('zoom_passcode');

        // Valid passcode succeeds -> passed directly (no post-test)
        $this->post(route('e-learning-karyawan.learn.complete', $zoomAssignment), [
            'zoom_passcode' => 'INTIRA-OK',
        ])->assertRedirect();
        $this->assertSame('passed', $zoomAssignment->fresh()->status);

        // Pre-test pending blocks PDF stream with 403
        $blockedPdfAssignment = $this->createModuleAssignment($fo, $deactivatedPdfModule, $branch, 'pre_test_pending', null, 2);
        $this->get(route('e-learning-karyawan.learn.pdf', $blockedPdfAssignment))->assertForbidden();
    }

    public function test_course_lazy_load_divisions_and_auto_pass_without_post_test(): void
    {
        $div1 = Division::create(['name' => 'Operasional', 'code' => 'ops']);
        $div2 = Division::create(['name' => 'Bisnis', 'code' => 'biz']);
        $branch = Branch::create(['name' => 'Cabang Kendari', 'code' => 'KDI-4A', 'timezone' => 'WITA', 'is_active' => true]);
        $fo = $this->createUser('fo_course', 'fo', $branch);

        $mod1 = ELearningModule::create([
            'title' => 'Modul Tanpa Post-Test 1',
            'slug' => 'modul-tanpa-pt-1',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'owner_division_id' => $div1->id,
            'is_active' => true,
        ]);

        // Inactive post-test should be treated as NO active post-test -> auto-pass
        ELearningAssessment::create([
            'module_id' => $mod1->id,
            'type' => 'post_test',
            'is_active' => false,
        ]);

        $mod2 = ELearningModule::create([
            'title' => 'Modul Tanpa Post-Test 2',
            'slug' => 'modul-tanpa-pt-2',
            'content_type' => 'assessment_only',
            'owner_role' => 'hr',
            'owner_division_id' => $div2->id,
            'is_active' => true,
        ]);

        $course = ELearningCourse::create([
            'title' => 'Event Tanpa Ujian Akhir',
            'target_role' => 'fo',
            'status' => 'published',
            'owner_role' => 'hr',
        ]);

        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $div1->id, 'is_completed' => true]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $div2->id, 'is_completed' => true]);

        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $mod1->id, 'division_id' => $div1->id, 'sort_order' => 1, 'is_mandatory' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $mod2->id, 'division_id' => $div2->id, 'sort_order' => 2, 'is_mandatory' => true]);

        $parentAssignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now(),
            'status' => 'assigned',
        ]);

        $child1 = $this->createModuleAssignment($fo, $mod1, $branch, 'assigned', $parentAssignment);
        $child2 = $this->createModuleAssignment($fo, $mod2, $branch, 'assigned', $parentAssignment);

        $this->actingAs($fo);

        // Belajar Saya & Course Detail
        $this->get(route('e-learning-karyawan.learn.index'))
            ->assertOk()
            ->assertSee('Event Tanpa Ujian Akhir');

        $this->get(route('e-learning-karyawan.learn.course', $parentAssignment))
            ->assertOk()
            ->assertSee('Modul Tanpa Post-Test 1')
            ->assertSee('Mulai Belajar')
            ->assertSee(route('e-learning-karyawan.learn.module', $child1), false)
            ->assertDontSee('{"division_id"')
            ->assertDontSee('Modul Tanpa Post-Test 2'); // Div 2 is lazy-loaded!

        // Lazy-load Div 2 HTML for the browser request, plus JSON for API clients.
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'])
            ->get(route('e-learning-karyawan.learn.course-division', [$parentAssignment, $div2->id]))
            ->assertOk()
            ->assertSee('Modul Tanpa Post-Test 2')
            ->assertSee('Tugas / Evaluasi')
            ->assertSee('Belum Mulai')
            ->assertSee('Mulai Belajar')
            ->assertSee(route('e-learning-karyawan.learn.module', $child2), false)
            ->assertDontSee('{"division_id"');

        $this->getJson(route('e-learning-karyawan.learn.course-division', [$parentAssignment, $div2->id]))
            ->assertOk()
            ->assertJsonPath('division_id', $div2->id)
            ->assertJsonPath('modules.0.module_id', $mod2->id);

        // Complete child 1 -> passed directly, parent becomes in_progress
        $this->post(route('e-learning-karyawan.learn.complete', $child1))->assertRedirect();
        $this->assertSame('passed', $child1->fresh()->status);
        $this->assertSame('in_progress', $parentAssignment->fresh()->status);

        // Complete child 2 -> passed directly, parent automatically becomes passed + certificate_code
        $this->post(route('e-learning-karyawan.learn.complete', $child2))->assertRedirect();
        $parentAssignment->refresh();
        $this->assertSame('passed', $parentAssignment->status);
        $this->assertStringStartsWith('CERT-INTIRA-', (string) $parentAssignment->certificate_code);
    }

    public function test_active_post_test_with_zero_active_questions_auto_passes_and_propagates_course_completion(): void
    {
        $division = Division::create(['name' => 'Operasional', 'code' => 'ops-zero-pt']);
        $branch = Branch::create(['name' => 'Cabang Zero PT', 'code' => 'ZERO-PT', 'timezone' => 'Asia/Jakarta', 'is_active' => true]);
        $learner = $this->createUser('fo_zero_post_test', 'fo', $branch);
        $module = ELearningModule::create([
            'title' => 'Materi dengan Post-Test Kosong',
            'slug' => 'materi-post-test-kosong',
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/example',
            'min_duration_seconds' => 0,
            'version' => 1,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        $assessment = ELearningAssessment::create([
            'module_id' => $module->id,
            'type' => 'post_test',
            'passing_grade' => 80,
            'max_attempts' => 2,
            'is_active' => true,
        ]);
        $course = ELearningCourse::create(['title' => 'Course dengan materi kosong', 'target_role' => 'fo', 'status' => 'published', 'owner_role' => 'hr']);
        $parent = ELearningAssignment::create([
            'user_id' => $learner->id,
            'participant_name_snapshot' => $learner->name,
            'participant_role_snapshot' => 'fo',
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'module_version' => 1,
            'assigned_by_role' => 'hr',
            'assigned_at' => now(),
            'status' => 'in_progress',
        ]);
        ELearningCourseItem::create([
            'course_id' => $course->id,
            'module_id' => $module->id,
            'division_id' => $division->id,
            'sort_order' => 1,
            'is_mandatory' => true,
        ]);
        $assignment = $this->createModuleAssignment($learner, $module, $branch, 'in_progress', $parent);

        $response = $this->actingAs($learner)->post(route('e-learning-karyawan.learn.complete', $assignment));
        $response->assertRedirect(route('e-learning-karyawan.learn.module', $assignment));

        $assignment->refresh();
        $this->assertSame('passed', $assignment->status);
        $this->assertNull($assignment->best_post_test_score);
        $this->assertNotNull($assignment->completed_at);
        $this->assertMatchesRegularExpression('/^CERT-INTIRA-\d{4}-[A-Z0-9]{6}$/', $assignment->certificate_code);
        $this->assertSame('passed', $parent->fresh()->status);
        $this->assertNotNull($parent->fresh()->certificate_code);

        $anotherModule = ELearningModule::create([
            'title' => 'Materi dibuka dari URL Post-Test',
            'slug' => 'url-post-test-kosong',
            'content_type' => 'canva',
            'content_url' => 'https://www.canva.com/design/empty',
            'min_duration_seconds' => 0,
            'version' => 1,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);
        $emptyAssessment = ELearningAssessment::create([
            'module_id' => $anotherModule->id,
            'type' => 'post_test',
            'is_active' => true,
        ]);
        $anotherAssignment = $this->createModuleAssignment($learner, $anotherModule, $branch, 'post_test_pending', null, 2);
        $existingAttempt = ELearningAttempt::create([
            'assignment_id' => $anotherAssignment->id,
            'assessment_id' => $emptyAssessment->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinute(),
            'status' => 'in_progress',
        ]);

        $this->get(route('e-learning-karyawan.assessments.attempt', $existingAttempt))
            ->assertRedirect(route('e-learning-karyawan.learn.module', $anotherAssignment));
        $this->get(route('e-learning-karyawan.assessments.intro', [$anotherAssignment, 'post_test']))
            ->assertRedirect(route('e-learning-karyawan.learn.module', $anotherAssignment));
        $this->assertSame('passed', $anotherAssignment->fresh()->status);
        $this->assertSame('completed', $existingAttempt->fresh()->status);
        $this->assertNull($anotherAssignment->fresh()->best_post_test_score);
    }

    public function test_youtube_allows_completion_at_90_percent_of_precise_player_duration(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 11, 0, 0, config('app.timezone')));

        $branch = Branch::create(['name' => 'Cabang 90%', 'code' => 'PCT-90', 'timezone' => 'WIB', 'is_active' => true]);
        $fo = $this->createUser('fo_pct90', 'fo', $branch);

        // Module configured without youtube_duration_seconds -> relies on precise player.getDuration()
        $ytModule = ELearningModule::create([
            'title' => 'Video Presisi 100 Detik',
            'slug' => 'video-presisi-100',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=abc9090',
            'min_duration_seconds' => 30,
            'youtube_duration_seconds' => null,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $assignment = $this->createModuleAssignment($fo, $ytModule, $branch);
        $this->actingAs($fo)->get(route('e-learning-karyawan.learn.module', $assignment))->assertOk();

        // Watch only 50s (< 90% of 100s) and try to complete with ended=true -> rejected!
        $this->travel(50)->seconds();
        $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'current_time' => 50,
            'ended' => true,
            'video_duration' => 100,
        ])->assertOk();

        $this->post(route('e-learning-karyawan.learn.complete', $assignment), [
            'video_duration' => 100,
        ])->assertSessionHasErrors('content');

        // Watch another 42s (total watched_seconds = 92s >= 90% of 100s) -> allowed to pass!
        $this->travel(42)->seconds();
        $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'current_time' => 92,
            'ended' => true,
            'video_duration' => 100,
        ])->assertOk();

        $this->post(route('e-learning-karyawan.learn.complete', $assignment), [
            'video_duration' => 100,
        ])->assertRedirect();

        $this->assertSame('passed', $assignment->fresh()->status);
    }
}
