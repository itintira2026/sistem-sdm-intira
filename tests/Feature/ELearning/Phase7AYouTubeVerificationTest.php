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
use App\Services\ELearning\YoutubeVerificationService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase7AYouTubeVerificationTest extends TestCase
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

    public function test_shorts_url_parsing_standard_16_9_player_and_short_video_unlock(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 17, 10, 0, 0, config('app.timezone')));

        $verifier = app(YoutubeVerificationService::class);
        $this->assertSame('abcDEF12345', $verifier->extractVideoId('https://www.youtube.com/shorts/abcDEF12345?feature=share'));
        $this->assertSame('abcDEF12345', $verifier->extractVideoId('https://youtu.be/abcDEF12345'));
        $this->assertSame('abcDEF12345', $verifier->extractVideoId('https://www.youtube.com/live/abcDEF12345'));
        $this->assertNull($verifier->extractVideoId('https://evil.example.com/shorts/abcDEF12345'));

        $branch = Branch::create(['name' => 'Cabang Shorts', 'code' => 'SHRT-7A', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $fo = $this->makeUser('fo_shorts', 'fo', $branch);

        // 15-second YouTube Shorts (<30s) renders in standard 16:9 container and unlocks on ENDED
        $module = ELearningModule::create([
            'title' => 'SOP Singkat 15 Detik',
            'slug' => 'sop-singkat-15-detik',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/shorts/sHorT123456',
            'min_duration_seconds' => 30,
            'youtube_duration_seconds' => 15,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $assignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subHour(),
            'status' => 'assigned',
        ]);

        $this->actingAs($fo)->get(route('e-learning-karyawan.learn.module', $assignment))
            ->assertOk()
            ->assertSee('el-youtube-container w-full aspect-video', false)
            ->assertSee('https://www.youtube-nocookie.com/embed/sHorT123456', false);

        // Watch 15 seconds and complete
        $this->travel(15)->seconds();
        $this->postJson(route('e-learning-karyawan.learn.heartbeat', $assignment), [
            'current_time' => 15,
            'ended' => true,
            'video_duration' => 15,
        ])->assertOk();

        $this->post(route('e-learning-karyawan.learn.complete', $assignment), [
            'video_duration' => 15,
        ])->assertRedirect();

        $this->assertSame('passed', $assignment->fresh()->status);
    }

    public function test_oembed_proxy_handles_ok_blocked_timeout_and_rejects_non_youtube_urls(): void
    {
        $hr = $this->makeUser('hr_proxy', 'hr');
        $fo = $this->makeUser('fo_proxy', 'fo');

        // Learner cannot call check-youtube
        $this->actingAs($fo)
            ->postJson(route('e-learning-karyawan.modules.check-youtube'), ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])
            ->assertForbidden();

        // Non-YouTube / SSRF attempt is blocked without making external call
        Http::fake([
            'www.youtube.com/*' => function ($request) {
                $urlParam = $request->data()['url'] ?? '';
                if (str_contains($urlParam, 'priv1234567')) {
                    return Http::response('', 401);
                }
                if (str_contains($urlParam, 'forb1234567')) {
                    return Http::response('', 403);
                }
                if (str_contains($urlParam, 'miss1234567')) {
                    return Http::response('', 404);
                }
                if (str_contains($urlParam, 'slow1234567')) {
                    throw new ConnectionException('Connection timed out');
                }

                return Http::response([
                    'title' => 'SOP Pelayanan',
                    'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
                ], 200);
            },
        ]);

        $this->actingAs($hr)
            ->postJson(route('e-learning-karyawan.modules.check-youtube'), ['url' => 'http://169.254.169.254/latest/meta-data'])
            ->assertOk()
            ->assertJsonPath('status', 'blocked');

        $this->actingAs($hr)
            ->postJson(route('e-learning-karyawan.modules.check-youtube'), ['url' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('video_id', 'dQw4w9WgXcQ')
            ->assertJsonPath('title', 'SOP Pelayanan');

        foreach (['priv1234567', 'forb1234567', 'miss1234567'] as $blockedId) {
            $this->actingAs($hr)
                ->postJson(route('e-learning-karyawan.modules.check-youtube'), ['url' => 'https://www.youtube.com/watch?v='.$blockedId])
                ->assertOk()
                ->assertJsonPath('status', 'blocked');
        }

        $this->actingAs($hr)
            ->postJson(route('e-learning-karyawan.modules.check-youtube'), ['url' => 'https://www.youtube.com/watch?v=slow1234567'])
            ->assertOk()
            ->assertJsonPath('status', 'timeout');

        // Saving YouTube module requires youtube_duration_seconds >= 1
        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.modules.store'), [
                'title' => 'Modul Tanpa Durasi',
                'content_type' => 'youtube',
                'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'youtube_duration_seconds' => 0,
            ])
            ->assertSessionHasErrors('youtube_duration_seconds');
    }

    public function test_preflight_blocks_broken_video_on_assign_and_publish_and_warns_on_timeout(): void
    {
        $div = Division::create(['name' => 'Operasional', 'code' => 'ops-7a']);
        $branch = Branch::create(['name' => 'Cabang Preflight', 'code' => 'PF-7A', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $hr = $this->makeUser('hr_preflight', 'hr');
        $fo = $this->makeUser('fo_preflight', 'fo', $branch);

        $blockedMod = ELearningModule::create([
            'title' => 'Video Pribadi Rusak',
            'slug' => 'video-pribadi-rusak',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=dead1234567',
            'youtube_duration_seconds' => 120,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $timeoutMod = ELearningModule::create([
            'title' => 'Video Timeout Sementara',
            'slug' => 'video-timeout-sementara',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=slow1234567',
            'youtube_duration_seconds' => 90,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        Http::fake([
            'www.youtube.com/*' => function ($request) {
                $url = $request->data()['url'] ?? '';
                if (str_contains($url, 'dead1234567')) {
                    return Http::response('', 403);
                }
                if (str_contains($url, 'slow1234567')) {
                    throw new ConnectionException('Timed out');
                }

                return Http::response(['title' => 'OK'], 200);
            },
        ]);

        // Blocked video rejects standalone assignment
        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.assignments.store'), [
                'module_id' => $blockedMod->id,
                'user_ids' => [$fo->id],
                'branch_ids' => [$fo->id => $branch->id],
            ])
            ->assertSessionHasErrors('module_id');
        $this->assertSame(0, ELearningAssignment::count());

        // Timeout video allows assignment with yellow warning
        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.assignments.store'), [
                'module_id' => $timeoutMod->id,
                'user_ids' => [$fo->id],
                'branch_ids' => [$fo->id => $branch->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHas('warning');
        $this->assertSame(1, ELearningAssignment::count());

        // Blocked video rejects Course publish
        $course = ELearningCourse::create([
            'title' => 'Event Pre-Flight',
            'target_role' => 'fo',
            'status' => 'draft',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $div->id, 'is_completed' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $blockedMod->id, 'division_id' => $div->id, 'sort_order' => 1, 'is_mandatory' => true]);

        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.courses.publish', $course))
            ->assertSessionHasErrors('course');
        $this->assertSame('draft', $course->fresh()->status);
    }

    public function test_silent_learner_error_ping_logs_error_and_recheck_clears_when_ok(): void
    {
        $branch = Branch::create(['name' => 'Cabang Error', 'code' => 'ERR-7A', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $hr = $this->makeUser('hr_err', 'hr');
        $fo = $this->makeUser('fo_err', 'fo', $branch);
        $otherFo = $this->makeUser('fo_err_other', 'fo', $branch);

        $module = ELearningModule::create([
            'title' => 'Video Mendadak Privat',
            'slug' => 'video-mendadak-privat',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'youtube_duration_seconds' => 180,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $assignment = ELearningAssignment::create([
            'user_id' => $fo->id,
            'participant_name_snapshot' => $fo->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branch->id,
            'assigned_at' => now()->subDay(),
            'max_watched_seconds' => 45,
            'status' => 'in_progress',
        ]);

        // Another user cannot report error for this assignment
        $this->actingAs($otherFo)
            ->postJson(route('e-learning-karyawan.learn.report-video-error', $assignment), ['error_code' => '150'])
            ->assertForbidden();

        // Learner reports error 150 -> stores timestamp & code on assignment + module, preserves max_watched_seconds
        $this->actingAs($fo)
            ->postJson(route('e-learning-karyawan.learn.report-video-error', $assignment), ['error_code' => '150'])
            ->assertOk()
            ->assertJsonPath('recorded', true);

        $assignment->refresh();
        $module->refresh();
        $this->assertNotNull($assignment->last_video_error_at);
        $this->assertSame('150', $assignment->last_video_error_code);
        $this->assertSame(45, $assignment->max_watched_seconds);
        $this->assertNotNull($module->last_video_error_at);
        $this->assertSame('150', $module->last_video_error_code);

        // Module detail surfaces red alert and Cek Ulang Akses Video button
        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.modules.show', $module))
            ->assertOk()
            ->assertSee('Kendala Pemutaran Video Terdeteksi')
            ->assertSee('150')
            ->assertSee('Cek Ulang Akses Video');

        // Re-check with OK response clears module error
        Http::fake(['www.youtube.com/*' => Http::response(['title' => 'Restored Video'], 200)]);

        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.modules.recheck-youtube', $module))
            ->assertRedirect()
            ->assertSessionHas('success');

        $module->refresh();
        $this->assertNull($module->last_video_error_at);
        $this->assertNull($module->last_video_error_code);
    }
}
