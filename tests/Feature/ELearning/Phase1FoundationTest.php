<?php

namespace Tests\Feature\ELearning;

use App\Models\Branch;
use App\Models\Division;
use App\Models\ELearning\ELearningAssessment;
use App\Models\ELearning\ELearningAssignment;
use App\Models\ELearning\ELearningCourse;
use App\Models\ELearning\ELearningCourseDivision;
use App\Models\ELearning\ELearningCourseItem;
use App\Models\ELearning\ELearningModule;
use App\Models\ELearning\ELearningQuestion;
use App\Models\ELearning\ELearningQuestionOption;
use App\Models\ELearning\ELearningWatchLog;
use App\Models\ELearningKaryawan;
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\TimezoneResolverService;
use Carbon\Carbon;
use Database\Seeders\ELearningDemoSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase1FoundationTest extends TestCase
{
    private const ALL_11_TABLES = [
        'e_learning_modules',
        'e_learning_courses',
        'e_learning_course_divisions',
        'e_learning_course_items',
        'e_learning_assessments',
        'e_learning_questions',
        'e_learning_question_options',
        'e_learning_assignments',
        'e_learning_attempts',
        'e_learning_attempt_answers',
        'e_learning_watch_logs',
    ];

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

    private function createUser(string $username, string $role, ?Division $division = null, ?Branch $branch = null, bool $isManager = false): User
    {
        $user = User::create([
            'name' => ucfirst(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
            'division_id' => $division?->id,
        ]);

        $user->assignRole($role);

        if ($branch !== null) {
            $user->branches()->attach($branch->id, [
                'is_manager' => $isManager,
                'is_active' => true,
            ]);
        }

        return $user;
    }

    public function test_all_11_e_learning_tables_migrate_cleanly(): void
    {
        foreach (self::ALL_11_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table {$table} to exist.");
        }

        $this->assertTrue(Schema::hasColumn('e_learning_course_items', 'locked_module_version'));
        $this->assertTrue(Schema::hasColumn('e_learning_assignments', 'parent_assignment_key'));
        $this->assertTrue(Schema::hasColumn('e_learning_assignments', 'participant_name_snapshot'));
        $this->assertTrue(Schema::hasColumn('e_learning_assignments', 'certificate_code'));
    }

    public function test_demo_seeder_populates_records_without_touching_core_tables(): void
    {
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $divHr = Division::create(['name' => 'HR', 'code' => 'hr']);
        $branch = Branch::create(['name' => 'Cabang Makassar', 'code' => 'MKS-01', 'timezone' => 'Asia/Makassar', 'is_active' => true]);

        $this->createUser('hr_admin', 'hr');
        $this->createUser('fo_demo', 'fo', null, $branch);

        $beforeCounts = [
            'users' => DB::table('users')->count(),
            'branches' => DB::table('branches')->count(),
            'branch_users' => DB::table('branch_users')->count(),
            'divisions' => DB::table('divisions')->count(),
            'roles' => DB::table('roles')->count(),
            'permissions' => DB::table('permissions')->count(),
        ];

        $this->seed(ELearningDemoSeeder::class);

        $afterCounts = [
            'users' => DB::table('users')->count(),
            'branches' => DB::table('branches')->count(),
            'branch_users' => DB::table('branch_users')->count(),
            'divisions' => DB::table('divisions')->count(),
            'roles' => DB::table('roles')->count(),
            'permissions' => DB::table('permissions')->count(),
        ];

        $this->assertSame($beforeCounts, $afterCounts);
        $this->assertSame(1, ELearningCourse::count());
        $this->assertSame(3, ELearningModule::count());
        $this->assertEqualsCanonicalizing(
            ['youtube', 'pdf', 'assessment_only'],
            ELearningModule::pluck('content_type')->all()
        );
        $this->assertSame(2, ELearningCourseDivision::count());
        $this->assertSame(3, ELearningCourseItem::count());
        $this->assertSame(4, ELearningAssessment::count());
        $this->assertSame(8, ELearningQuestion::count());
        $this->assertEqualsCanonicalizing(
            ['multiple_choice', 'essay', 'file_upload'],
            ELearningQuestion::query()->distinct()->pluck('question_type')->all()
        );

        foreach (ELearningQuestion::where('question_type', 'multiple_choice')->get() as $mcq) {
            $this->assertSame(1, $mcq->options()->where('is_correct', true)->count());
        }

        // Running seeder twice remains idempotent
        $this->seed(ELearningDemoSeeder::class);
        $this->assertSame(1, ELearningCourse::count());
        $this->assertSame(3, ELearningModule::count());

        // Hidden answer key check
        $option = ELearningQuestionOption::firstOrFail();
        $this->assertArrayNotHasKey('is_correct', $option->toArray());

        // ELearningKaryawan legacy bridge sanity
        $this->assertSame(3, ELearningKaryawan::activeModules()->count());
        $this->assertSame(1, ELearningKaryawan::publishedCourses()->count());
        $this->assertSame(5, ELearningKaryawan::assignmentsForUser(User::where('username', 'fo_demo')->firstOrFail())->count());
    }

    public function test_demo_seeder_does_not_run_in_production_environment(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            (new ELearningDemoSeeder())->run();
            $this->assertSame(0, ELearningCourse::count());
            $this->assertSame(0, ELearningModule::count());
            $this->assertSame(0, ELearningAssignment::count());
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_hard_deleting_user_sets_assignment_user_id_to_null_and_preserves_snapshots(): void
    {
        Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $branch = Branch::create(['name' => 'Cabang Kendari', 'code' => 'KDI-01', 'timezone' => 'WITA', 'is_active' => true]);
        $this->createUser('hr_seed', 'hr');
        $learner = $this->createUser('fo_delete_me', 'fo', null, $branch);

        $this->seed(ELearningDemoSeeder::class);

        $assignmentCount = ELearningAssignment::where('user_id', $learner->id)->count();
        $this->assertGreaterThan(0, $assignmentCount);

        // Hard delete (matching UserController::destroy)
        $learner->delete();

        $preserved = ELearningAssignment::whereNull('user_id')->get();
        $this->assertCount($assignmentCount, $preserved);
        $this->assertSame('Fo delete me', $preserved->first()->participant_name_snapshot);
        $this->assertSame('fo', $preserved->first()->participant_role_snapshot);
        $this->assertSame('Cabang Kendari', $preserved->first()->participant_branch_snapshot);
    }

    public function test_assignment_accessors_is_overdue_replay_count_and_unique_parent_key(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 15, 30, 0, 'Asia/Jakarta')); // 16:30 WITA

        $witaBranch = Branch::create(['name' => 'Cabang WITA', 'code' => 'WITA-1', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $learner = $this->createUser('fo_accessors', 'fo', null, $witaBranch);
        $module = ELearningModule::create([
            'title' => 'Modul Accessor',
            'slug' => 'modul-accessor',
            'content_type' => 'youtube',
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        // Due at 16:00 WITA (15:00 WIB) -> already overdue at 15:30 WIB (16:30 WITA)
        $overdueDue = app(TimezoneResolverService::class)->parseDueDateInBranch('2026-12-03 16:00:00', 'Asia/Makassar');
        $overdueAssignment = ELearningAssignment::create([
            'user_id' => $learner->id,
            'participant_name_snapshot' => $learner->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $witaBranch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 1,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $witaBranch->id,
            'assigned_at' => now()->subDay(),
            'due_date' => $overdueDue,
            'status' => 'in_progress',
        ]);

        // Due at 17:00 WITA (16:00 WIB) -> NOT overdue yet at 15:30 WIB (16:30 WITA)
        $upcomingDue = app(TimezoneResolverService::class)->parseDueDateInBranch('2026-12-03 17:00:00', 'Asia/Makassar');
        $upcomingAssignment = ELearningAssignment::create([
            'user_id' => $learner->id,
            'participant_name_snapshot' => $learner->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $witaBranch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 2,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $witaBranch->id,
            'assigned_at' => now()->subDay(),
            'due_date' => $upcomingDue,
            'status' => 'in_progress',
        ]);

        // Passed assignment even with past due date is NEVER overdue
        $passedAssignment = ELearningAssignment::create([
            'user_id' => $learner->id,
            'participant_name_snapshot' => $learner->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $witaBranch->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $module->id,
            'assignment_sequence' => 3,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $witaBranch->id,
            'assigned_at' => now()->subDay(),
            'due_date' => $overdueDue,
            'status' => 'passed',
        ]);

        $this->assertTrue($overdueAssignment->is_overdue);
        $this->assertFalse($upcomingAssignment->is_overdue);
        $this->assertFalse($passedAssignment->is_overdue);
        $this->assertSame([$overdueAssignment->id], ELearningAssignment::overdue()->pluck('id')->all());
        $this->assertSame(0, $overdueAssignment->parent_assignment_key);

        // Replay count: page refreshes before first completion do NOT count as replays
        ELearningWatchLog::create([
            'assignment_id' => $overdueAssignment->id,
            'started_at' => now()->subMinutes(30),
            'ended_at' => now()->subMinutes(28),
            'duration_seconds' => 120,
            'is_completed_session' => false,
        ]);
        $this->assertSame(0, $overdueAssignment->fresh()->replay_count);

        // First completed session
        ELearningWatchLog::create([
            'assignment_id' => $overdueAssignment->id,
            'started_at' => now()->subMinutes(25),
            'ended_at' => now()->subMinutes(20),
            'duration_seconds' => 300,
            'is_completed_session' => true,
        ]);
        $this->assertSame(0, $overdueAssignment->fresh()->replay_count);

        // Replay count is completed sessions after the first one.
        ELearningWatchLog::create([
            'assignment_id' => $overdueAssignment->id,
            'started_at' => now()->subMinutes(15),
            'ended_at' => now()->subMinutes(12),
            'duration_seconds' => 180,
            'is_completed_session' => false,
        ]);
        ELearningWatchLog::create([
            'assignment_id' => $overdueAssignment->id,
            'started_at' => now()->subMinutes(10),
            'ended_at' => now()->subMinutes(5),
            'duration_seconds' => 300,
            'is_completed_session' => true,
        ]);
        $this->assertSame(1, $overdueAssignment->fresh()->replay_count);
    }

    public function test_permission_service_enforces_hybrid_hr_and_role_hierarchy(): void
    {
        $perms = app(ELearningPermissionService::class);

        $divHr = Division::create(['name' => 'HR', 'code' => 'hr']);
        $divIt = Division::create(['name' => 'IT', 'code' => 'it']);
        $divBiz = Division::create(['name' => 'Bisnis', 'code' => 'bisnis']);

        $branchA = Branch::create(['name' => 'Cabang A', 'code' => 'CAB-A', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'Cabang B', 'code' => 'CAB-B', 'timezone' => 'Asia/Makassar', 'is_active' => true]);

        $hrRoleUser = $this->createUser('u_hr', 'hr');
        $hrStaffUser = $this->createUser('u_hr_staff', 'staff', $divHr);
        $itStaffUser = $this->createUser('u_it_staff', 'staff', $divIt);
        $itKadivUser = $this->createUser('u_it_kadiv', 'kadiv', $divIt);
        $bizKadivUser = $this->createUser('u_biz_kadiv', 'kadiv', $divBiz);
        $korwilA = $this->createUser('u_korwil_a', 'korwil', null, $branchA);
        $amA = $this->createUser('u_am_a', 'manager', null, $branchA, true);
        $foA = $this->createUser('u_fo_a', 'fo', null, $branchA);
        $foB = $this->createUser('u_fo_b', 'fo', null, $branchB);

        $this->assertTrue($perms->isHr($hrRoleUser));
        $this->assertTrue($perms->isHr($hrStaffUser));
        $this->assertFalse($perms->isHr($itStaffUser));
        $this->assertFalse($perms->isHr($itKadivUser));

        // Anti-rolling ownership on modules
        $itModule = ELearningModule::create([
            'title' => 'Modul IT',
            'slug' => 'modul-it',
            'content_type' => 'pdf',
            'owner_role' => 'kadiv',
            'owner_division_id' => $divIt->id,
            'created_by' => $itKadivUser->id,
            'is_active' => true,
        ]);
        $incomingItKadiv = $this->createUser('u_it_kadiv_new', 'kadiv', $divIt);

        $this->assertTrue($perms->canManageModule($incomingItKadiv, $itModule));
        $this->assertFalse($perms->canManageModule($bizKadivUser, $itModule));
        $this->assertTrue($perms->canManageModule($hrStaffUser, $itModule));
        $this->assertFalse($perms->canManageModule($korwilA, $itModule));

        // Subordinate assignment scope
        $this->assertTrue($perms->canAssignTo($korwilA, $foA));
        $this->assertTrue($perms->canAssignTo($korwilA, $amA));
        $this->assertFalse($perms->canAssignTo($korwilA, $foB));
        $this->assertFalse($perms->canAssignTo($korwilA, $itStaffUser));

        $this->assertTrue($perms->canAssignTo($itKadivUser, $itStaffUser));
        $this->assertFalse($perms->canAssignTo($bizKadivUser, $itStaffUser));
        $this->assertTrue($perms->canAssignTo($bizKadivUser, $foB));
        $this->assertFalse($perms->canAssignTo($amA, $foA));

        // Reset attempt authorization
        $failedAssignment = ELearningAssignment::create([
            'user_id' => $foA->id,
            'participant_name_snapshot' => $foA->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branchA->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $itModule->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $korwilA->id,
            'assigned_by_role' => 'korwil',
            'assigned_branch_id' => $branchA->id,
            'assigned_at' => now()->subDays(2),
            'status' => 'failed',
        ]);

        $this->assertTrue($perms->canResetAttempt($korwilA, $failedAssignment));
        $this->assertTrue($perms->canResetAttempt($hrStaffUser, $failedAssignment));
        $this->assertTrue($perms->canResetAttempt($itKadivUser, $failedAssignment));
        $this->assertFalse($perms->canResetAttempt($amA, $failedAssignment));
        $this->assertFalse($perms->canResetAttempt($foA, $failedAssignment));
    }

    public function test_all_14_roles_load_e_learning_and_sidebar_routes_with_200(): void
    {
        $divIt = Division::create(['name' => 'IT', 'code' => 'it']);
        $branch = Branch::create(['name' => 'Cabang Test', 'code' => 'TST-01', 'timezone' => 'Asia/Makassar', 'is_active' => true]);

        foreach (ELearningPermissionService::ALL_ROLES as $role) {
            $division = in_array($role, ['kadiv', 'staff'], true) ? $divIt : null;
            $userBranch = in_array($role, ['fo', 'manager', 'korwil'], true) ? $branch : null;
            $user = $this->createUser('role_'.$role, $role, $division, $userBranch, $role === 'manager');

            $this->actingAs($user);

            $response = $this->get(route('e-learning-karyawan.index'));
            $response->assertOk();
            $response->assertSee('E-Learning Karyawan');
            $response->assertSee(route('e-learning-karyawan.learn.index'), false);
            $response->assertSee(route('e-learning-karyawan.certificates.index'), false);

            $canMonitor = $role !== 'fo';
            $canManageWorkspace = in_array($role, ['superadmin', 'hr', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional', 'ketua', 'owner', 'kadiv', 'korwil'], true);
            $canVerify = $canManageWorkspace;
            if ($canMonitor) {
                $response->assertSee(route('e-learning-karyawan.monitoring.index'), false);
            } else {
                $response->assertDontSee(route('e-learning-karyawan.monitoring.index'), false);
            }
            foreach (['assignments.index', 'modules.index', 'courses.index'] as $workspaceRoute) {
                $uri = route('e-learning-karyawan.'.$workspaceRoute);
                $canSeeRoute = $workspaceRoute === 'assignments.index' ? $canManageWorkspace : $canManageWorkspace;
                $canSeeRoute ? $response->assertSee($uri, false) : $response->assertDontSee($uri, false);
            }
            if ($canVerify) {
                $response->assertSee(route('e-learning-karyawan.certificates.verify'), false);
            } else {
                $response->assertDontSee(route('e-learning-karyawan.certificates.verify'), false);
            }
            if ($role === 'superadmin') {
                $response->assertSee(route('superadmin.e-learning-lampiran.index'), false);
            } else {
                $response->assertDontSee(route('superadmin.e-learning-lampiran.index'), false);
            }

            $this->get(route('e-learning-karyawan.learn.index'))->assertOk();
            $this->get(route('e-learning-karyawan.certificates.index'))->assertOk();

            if ($role === 'fo') {
                $this->get(route('e-learning-karyawan.monitoring.index'))->assertForbidden();
                $this->get(route('e-learning-karyawan.assignments.index'))->assertForbidden();
                $this->get(route('e-learning-karyawan.modules.index'))->assertForbidden();
                $this->get(route('e-learning-karyawan.courses.index'))->assertForbidden();
            } else {
                $this->get(route('e-learning-karyawan.monitoring.index'))->assertOk();
            }

            if (in_array($role, ['superadmin', 'hr', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional', 'ketua', 'owner', 'kadiv', 'korwil'], true)) {
                $this->get(route('e-learning-karyawan.assignments.index'))->assertOk();
                $this->get(route('e-learning-karyawan.modules.index'))->assertOk();
                $this->get(route('e-learning-karyawan.courses.index'))->assertOk();
            }

            if ($role === 'superadmin') {
                $this->get(route('superadmin.e-learning-lampiran.index'))->assertOk();
            } else {
                $this->get(route('superadmin.e-learning-lampiran.index'))->assertForbidden();
            }
        }
    }

    public function test_area_manager_helper_excludes_users_who_also_hold_korwil_role(): void
    {
        $branch = Branch::create(['name' => 'Cabang Helper', 'code' => 'HELP-AM', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $areaManager = $this->createUser('helper_am', 'manager', null, $branch, true);
        $fo = $this->createUser('helper_fo', 'fo', null, $branch);
        $korwilManager = $this->createUser('helper_korwil_manager', 'manager', null, $branch, true);
        $korwilManager->assignRole('korwil');
        $permissions = app(ELearningPermissionService::class);

        $this->assertTrue($permissions->isAreaManagerOnly($areaManager));
        $this->assertFalse($permissions->isAreaManagerOnly($korwilManager));
        $this->assertSame([$fo->id], $permissions->monitoringScope($areaManager)->pluck('users.id')->all());
        $this->assertContains($korwilManager->id, $permissions->monitoringScope($korwilManager)->pluck('users.id')->all());
    }
}
