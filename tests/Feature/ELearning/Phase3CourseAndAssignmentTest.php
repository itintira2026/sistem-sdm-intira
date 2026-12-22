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
use App\Models\User;
use App\Services\ELearning\AssignmentService;
use App\Services\ELearning\ELearningPermissionService;
use App\Services\ELearning\TimezoneResolverService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase3CourseAndAssignmentTest extends TestCase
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
        (require database_path('migrations/2026_12_18_000001_add_semver_columns_to_e_learning_modules_table.php'))->up();
        Http::fake([
            'www.youtube.com/*' => Http::response([
                'title' => 'Mock YouTube Video',
                'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
            ], 200),
        ]);

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (ELearningPermissionService::ALL_ROLES as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }
    }

    private function createUser(string $username, string $role, ?Division $division = null, array $branches = [], bool $isActive = true): User
    {
        $user = User::create([
            'name' => ucfirst(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => $isActive,
            'division_id' => $division?->id,
        ]);

        $user->assignRole($role);

        foreach ($branches as $entry) {
            if ($entry instanceof Branch) {
                $user->branches()->attach($entry->id, ['is_manager' => false, 'is_active' => true]);
            } else {
                $user->branches()->attach($entry['branch']->id, [
                    'is_manager' => $entry['is_manager'] ?? false,
                    'is_active' => $entry['is_active'] ?? true,
                ]);
            }
        }

        return $user;
    }

    public function test_hr_event_creation_kadiv_division_selection_deadline_and_publish_auto_distribution(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta'));

        $divOps = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $divIt = Division::create(['name' => 'IT', 'code' => 'it']);
        $divOther = Division::create(['name' => 'Umum', 'code' => 'umum']);

        $branchWib = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT-01', 'timezone' => 'WIB', 'is_active' => true]);

        $hr = $this->createUser('hr_event', 'hr');
        $kadivOps = $this->createUser('kadiv_ops', 'kadiv', $divOps);
        $kadivIt = $this->createUser('kadiv_it', 'kadiv', $divIt);
        $kadivOther = $this->createUser('kadiv_other', 'kadiv', $divOther);

        $foActive = $this->createUser('fo_active_1', 'fo', null, [$branchWib], true);
        $foInactive = $this->createUser('fo_inactive', 'fo', null, [$branchWib], false);
        $staffOps = $this->createUser('staff_ops', 'staff', $divOps);

        $modOps = ELearningModule::create([
            'title' => 'SOP Layanan Ops',
            'slug' => 'sop-layanan-ops',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=ops1',
            'version' => 1,
            'owner_role' => 'kadiv',
            'owner_division_id' => $divOps->id,
            'created_by' => $kadivOps->id,
            'is_active' => true,
        ]);

        // Add active pre-test to modOps
        ELearningAssessment::create([
            'module_id' => $modOps->id,
            'type' => 'pre_test',
            'passing_grade' => null,
            'max_attempts' => 1,
            'is_active' => true,
        ]);

        $modIt = ELearningModule::create([
            'title' => 'Keamanan Aplikasi IT',
            'slug' => 'keamanan-aplikasi-it-v2',
            'content_type' => 'pdf',
            'file_path' => 'e-learning/modules/it-v2.pdf',
            'version' => 2,
            'owner_role' => 'kadiv',
            'owner_division_id' => $divIt->id,
            'created_by' => $kadivIt->id,
            'is_active' => true,
        ]);

        // 1. HR creates draft Event targeting 'fo', mentioning Operasional & IT
        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.courses.store'), [
                'title' => 'Event Nasional Onboarding FO',
                'description' => 'Pelatihan lintas divisi untuk FO.',
                'target_role' => 'fo',
                'start_date' => '2026-12-03',
                'end_date' => '2026-12-10',
                'module_selection_deadline' => '2026-12-04 17:00:00',
                'division_ids' => [$divOps->id, $divIt->id],
            ])
            ->assertRedirect();

        $course = ELearningCourse::firstOrFail();
        $this->assertSame('draft', $course->status);
        $this->assertSame('fo', $course->target_role);
        $this->assertSame(2, $course->courseDivisions()->count());

        // 2. Uninvited kadiv cannot submit module selection
        $this->actingAs($kadivOther)
            ->post(route('e-learning-karyawan.courses.select-modules', $course), [
                'division_id' => $divOther->id,
                'module_ids' => [],
            ])
            ->assertForbidden();

        // 3. Kadiv Ops cannot edit IT tab or select IT module
        $this->actingAs($kadivOps)
            ->post(route('e-learning-karyawan.courses.select-modules', $course), [
                'division_id' => $divIt->id,
                'module_ids' => [$modIt->id],
            ])
            ->assertSessionHasErrors('division_id');

        $this->actingAs($kadivOps)
            ->post(route('e-learning-karyawan.courses.select-modules', $course), [
                'division_id' => $divOps->id,
                'module_ids' => [$modIt->id],
            ])
            ->assertSessionHasErrors('module_ids');

        // 4. Kadiv Ops selects own module cleanly
        $this->actingAs($kadivOps)
            ->post(route('e-learning-karyawan.courses.select-modules', $course), [
                'division_id' => $divOps->id,
                'module_ids' => [$modOps->id],
                'is_mandatory' => [$modOps->id => '1'],
            ])
            ->assertRedirect();

        $this->assertTrue(
            ELearningCourseDivision::where('course_id', $course->id)
                ->where('division_id', $divOps->id)
                ->firstOrFail()
                ->is_completed
        );

        // 5. Past deadline: IT Kadiv cannot select anymore, and HR screen highlights IT as pending
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 9, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($kadivIt)
            ->post(route('e-learning-karyawan.courses.select-modules', $course), [
                'division_id' => $divIt->id,
                'module_ids' => [$modIt->id],
            ])
            ->assertSessionHasErrors('deadline');

        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.courses.show', $course))
            ->assertOk()
            ->assertSee('elearning-ui')
            ->assertSee('Terlambat / Belum Isi');

        // HR extends deadline -> IT Kadiv can now select
        $this->actingAs($hr)
            ->put(route('e-learning-karyawan.courses.update', $course), [
                'title' => $course->title,
                'target_role' => 'fo',
                'start_date' => '2026-12-03',
                'end_date' => '2026-12-10',
                'module_selection_deadline' => '2026-12-06 17:00:00',
                'division_ids' => [$divOps->id, $divIt->id],
            ])
            ->assertRedirect();

        $this->actingAs($kadivIt)
            ->post(route('e-learning-karyawan.courses.select-modules', $course), [
                'division_id' => $divIt->id,
                'module_ids' => [$modIt->id],
                'is_mandatory' => [$modIt->id => '0'],
            ])
            ->assertRedirect();

        // 6. HR publishes Event -> locked_module_version populated + auto-distribution to active FO only
        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.courses.publish', $course))
            ->assertRedirect();

        $course->refresh();
        $this->assertSame('published', $course->status);

        $opsItem = ELearningCourseItem::where('course_id', $course->id)->where('module_id', $modOps->id)->firstOrFail();
        $itItem = ELearningCourseItem::where('course_id', $course->id)->where('module_id', $modIt->id)->firstOrFail();
        $this->assertSame(1, $opsItem->locked_module_version);
        $this->assertSame(2, $itItem->locked_module_version);

        // Active FO got 1 parent course assignment + 2 child module assignments; inactive FO & staff got 0
        $this->assertSame(0, ELearningAssignment::where('user_id', $foInactive->id)->count());
        $this->assertSame(0, ELearningAssignment::where('user_id', $staffOps->id)->count());

        $parent = ELearningAssignment::where('user_id', $foActive->id)
            ->where('assignable_type', ELearningCourse::class)
            ->firstOrFail();

        $this->assertSame(0, $parent->parent_assignment_key);
        $this->assertSame('Cabang Jakarta', $parent->participant_branch_snapshot);

        $children = ELearningAssignment::where('parent_assignment_id', $parent->id)->get()->keyBy('assignable_id');
        $this->assertCount(2, $children);
        $this->assertSame($parent->id, $children[$modOps->id]->parent_assignment_key);
        $this->assertSame('pre_test_pending', $children[$modOps->id]->status);
        $this->assertSame(1, $children[$modOps->id]->module_version);
        $this->assertSame('assigned', $children[$modIt->id]->status);
        $this->assertSame(2, $children[$modIt->id]->module_version);
    }

    public function test_korwil_subordinate_lock_and_branch_timezone_due_date(): void
    {
        $branchWib = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT-02', 'timezone' => 'WIB', 'is_active' => true]);
        $branchWit = Branch::create(['name' => 'Cabang Jayapura', 'code' => 'JYP-01', 'timezone' => 'WIT', 'is_active' => true]);
        $branchOther = Branch::create(['name' => 'Cabang Surabaya', 'code' => 'SBY-01', 'timezone' => 'WIB', 'is_active' => true]);

        $divIt = Division::create(['name' => 'IT', 'code' => 'it']);

        $korwil = $this->createUser('korwil_1', 'korwil', null, [$branchWib, $branchWit]);
        $amMulti = $this->createUser('am_multi', 'manager', null, [
            ['branch' => $branchWib, 'is_manager' => true],
            ['branch' => $branchWit, 'is_manager' => true],
        ]);
        $foOwned = $this->createUser('fo_owned', 'fo', null, [$branchWib]);
        $foOutside = $this->createUser('fo_outside', 'fo', null, [$branchOther]);
        $staffIt = $this->createUser('staff_it', 'staff', $divIt);

        $publicMod = ELearningModule::create([
            'title' => 'Modul Publik Lapangan',
            'slug' => 'modul-publik-lapangan',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=fld',
            'is_public_library' => true,
            'owner_role' => 'hr',
            'is_active' => true,
        ]);

        $this->actingAs($korwil);

        // Recipient list page renders only subordinates in Korwil's branches
        $this->get(route('e-learning-karyawan.assignments.create'))
            ->assertOk()
            ->assertSee('elearning-ui')
            ->assertSee($foOwned->name)
            ->assertSee($amMulti->name)
            ->assertSee('x-data="assignmentParticipantPicker"', false)
            ->assertDontSee('this.matchesFilter(id)); }, toggleUser(id) {')
            ->assertDontSee('}">')
            ->assertDontSee($foOutside->name)
            ->assertDontSee($staffIt->name);

        // Cannot assign to FO outside Korwil's branches
        $this->post(route('e-learning-karyawan.assignments.store'), [
            'module_id' => $publicMod->id,
            'user_ids' => [$foOutside->id],
            'due_date' => '2026-12-15',
        ])->assertSessionHasErrors('user_ids');

        // Multi-branch AM requires explicit branch selection
        $this->post(route('e-learning-karyawan.assignments.store'), [
            'module_id' => $publicMod->id,
            'user_ids' => [$amMulti->id],
            'due_date' => '2026-12-15',
        ])->assertSessionHasErrors("branch_ids.{$amMulti->id}");

        // Assigning to multi-branch AM with explicit WIT branch + single-branch FO (WIB) succeeds
        $this->post(route('e-learning-karyawan.assignments.store'), [
            'module_id' => $publicMod->id,
            'user_ids' => [$amMulti->id, $foOwned->id],
            'branch_ids' => [$amMulti->id => $branchWit->id],
            'due_date' => '2026-12-15',
        ])->assertRedirect(route('e-learning-karyawan.assignments.index'))
            ->assertSessionHasNoErrors();

        $amAssign = ELearningAssignment::where('user_id', $amMulti->id)->firstOrFail();
        $foAssign = ELearningAssignment::where('user_id', $foOwned->id)->firstOrFail();

        $this->assertSame($branchWit->id, $amAssign->assigned_branch_id);
        $this->assertSame('Cabang Jayapura', $amAssign->participant_branch_snapshot);
        // 2026-12-15 23:59:59 WIT = 2026-12-15 21:59:59 WIB (app timezone)
        $this->assertSame('2026-12-15 21:59:59', $amAssign->due_date->format('Y-m-d H:i:s'));

        $this->assertSame($branchWib->id, $foAssign->assigned_branch_id);
        // 2026-12-15 23:59:59 WIB
        $this->assertSame('2026-12-15 23:59:59', $foAssign->due_date->format('Y-m-d H:i:s'));
    }

    public function test_parent_assignment_key_isolation_and_concurrent_sequence_retry(): void
    {
        $branch = Branch::create(['name' => 'Cabang Makassar', 'code' => 'MKS-02', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'operasional']);

        $hr = $this->createUser('hr_seq', 'hr');
        $fo = $this->createUser('fo_seq', 'fo', null, [$branch]);

        $module = ELearningModule::create([
            'title' => 'Modul Re-Training',
            'slug' => 'modul-re-training',
            'content_type' => 'pdf',
            'file_path' => 'e-learning/modules/retrain.pdf',
            'owner_role' => 'hr',
            'owner_division_id' => $divOps->id,
            'is_active' => true,
        ]);

        // Publish Course containing $module -> creates child assignment with parent_assignment_key = $courseParent->id
        $course = ELearningCourse::create([
            'title' => 'Event Wajib',
            'target_role' => 'fo',
            'status' => 'draft',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);
        ELearningCourseItem::create([
            'course_id' => $course->id,
            'module_id' => $module->id,
            'division_id' => $divOps->id,
            'sort_order' => 1,
        ]);

        $this->actingAs($hr)
            ->post(route('e-learning-karyawan.courses.publish', $course))
            ->assertRedirect();

        $courseChild = ELearningAssignment::where('user_id', $fo->id)
            ->where('assignable_type', ELearningModule::class)
            ->where('parent_assignment_key', '>', 0)
            ->firstOrFail();
        $this->assertSame(1, $courseChild->assignment_sequence);

        // Standalone assignment of the SAME module MUST start at sequence 1 (isolated by parent_assignment_key = 0)
        $this->post(route('e-learning-karyawan.assignments.store'), [
            'module_id' => $module->id,
            'user_ids' => [$fo->id],
        ])->assertRedirect();

        $standalone1 = ELearningAssignment::where('user_id', $fo->id)
            ->where('assignable_type', ELearningModule::class)
            ->where('parent_assignment_key', 0)
            ->where('assignment_sequence', 1)
            ->firstOrFail();
        $this->assertNull($standalone1->parent_assignment_id);

        // Second standalone re-training increments to sequence 2
        $this->post(route('e-learning-karyawan.assignments.store'), [
            'module_id' => $module->id,
            'user_ids' => [$fo->id],
        ])->assertRedirect();

        $standalone2 = ELearningAssignment::where('user_id', $fo->id)
            ->where('assignable_type', ELearningModule::class)
            ->where('parent_assignment_key', 0)
            ->where('assignment_sequence', 2)
            ->firstOrFail();
        $this->assertSame(2, $standalone2->assignment_sequence);

        // Verify duplicate-key QueryException retry yields sequence 3 cleanly without unhandled exception
        $injectedConflictOnce = false;
        DB::listen(function ($query) use (&$injectedConflictOnce): void {
            if (! $injectedConflictOnce && str_contains($query->sql, 'insert into "e_learning_assignments"')) {
                $injectedConflictOnce = true;
                throw new QueryException(
                    'sqlite',
                    $query->sql,
                    $query->bindings,
                    new \PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed')
                );
            }
        });

        $retriedAssignment = app(AssignmentService::class)->createStandaloneAssignmentWithRetry(
            $hr,
            'hr',
            $module,
            $fo,
            $branch,
            null,
            false
        );

        $this->assertTrue($injectedConflictOnce);
        $this->assertSame(3, $retriedAssignment->assignment_sequence);
        $this->assertSame(0, $retriedAssignment->parent_assignment_key);
    }

    public function test_kadiv_and_director_hierarchy_locks_on_assignments(): void
    {
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $divIt = Division::create(['name' => 'IT', 'code' => 'it']);
        $branch = Branch::create(['name' => 'Cabang Demo', 'code' => 'DM-01', 'timezone' => 'WITA', 'is_active' => true]);

        $direktur = $this->createUser('dir_utama', 'direktur_utama');
        $kadivOps = $this->createUser('kadiv_ops_h', 'kadiv', $divOps);
        $staffOps = $this->createUser('staff_ops_h', 'staff', $divOps);
        $staffIt = $this->createUser('staff_it_h', 'staff', $divIt);
        $fo = $this->createUser('fo_h', 'fo', null, [$branch]);
        $am = $this->createUser('am_h', 'manager', null, [$branch]);

        $opsModule = ELearningModule::create([
            'title' => 'Modul Operasional H',
            'slug' => 'modul-operasional-h',
            'content_type' => 'youtube',
            'content_url' => 'https://www.youtube.com/watch?v=h1',
            'owner_role' => 'kadiv',
            'owner_division_id' => $divOps->id,
            'created_by' => $kadivOps->id,
            'is_active' => true,
        ]);

        // Kadiv Ops can assign to own division staff & field FO, NOT other division staff
        $this->actingAs($kadivOps)
            ->post(route('e-learning-karyawan.assignments.store'), [
                'module_id' => $opsModule->id,
                'user_ids' => [$staffIt->id],
            ])
            ->assertSessionHasErrors('user_ids');

        $this->actingAs($kadivOps)
            ->post(route('e-learning-karyawan.assignments.store'), [
                'module_id' => $opsModule->id,
                'user_ids' => [$staffOps->id, $fo->id],
            ])
            ->assertRedirect(route('e-learning-karyawan.assignments.index'))
            ->assertSessionHasNoErrors();

        // Direktur can assign to Kadiv
        $this->actingAs($direktur)
            ->post(route('e-learning-karyawan.assignments.store'), [
                'module_id' => $opsModule->id,
                'user_ids' => [$kadivOps->id],
            ])
            ->assertRedirect(route('e-learning-karyawan.assignments.index'))
            ->assertSessionHasNoErrors();

        // AM (manager), Staff, FO get 403 on assignment workspace
        foreach ([$am, $staffOps, $fo] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get(route('e-learning-karyawan.assignments.index'))
                ->assertForbidden();
            $this->actingAs($unauthorized)
                ->get(route('e-learning-karyawan.assignments.create'))
                ->assertForbidden();
        }
    }

    public function test_cancel_assignment_allowed_only_for_assigned_by_assigner_hr_or_superadmin(): void
    {
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $branch = Branch::create(['name' => 'Cabang Cancel', 'code' => 'CNC-01', 'timezone' => 'WITA', 'is_active' => true]);

        $hr = $this->createUser('hr_cancel', 'hr');
        $kadiv1 = $this->createUser('kadiv_cancel_1', 'kadiv', $divOps);
        $kadiv2 = $this->createUser('kadiv_cancel_2', 'kadiv', $divOps);
        $fo = $this->createUser('fo_cancel', 'fo', null, [$branch]);

        $module = ELearningModule::create([
            'title' => 'Modul Cancel',
            'slug' => 'modul-cancel',
            'content_type' => 'pdf',
            'file_path' => 'e-learning/modules/cancel.pdf',
            'owner_role' => 'kadiv',
            'owner_division_id' => $divOps->id,
            'created_by' => $kadiv1->id,
            'is_active' => true,
        ]);

        // Create page shows branch filter, division filter, instant search, select all, and selected badge summary
        $this->actingAs($kadiv1)
            ->get(route('e-learning-karyawan.assignments.create'))
            ->assertOk()
            ->assertSee('js-select2-branch')
            ->assertSee('js-select2-division')
            ->assertSee('Pilih Semua yang Tampil')
            ->assertSee('Peserta Terpilih');

        // Assign by kadiv1 -> status = assigned
        $this->post(route('e-learning-karyawan.assignments.store'), [
            'module_id' => $module->id,
            'user_ids' => [$fo->id],
        ])->assertRedirect();

        $assigned = ELearningAssignment::where('user_id', $fo->id)->firstOrFail();
        $this->assertSame('assigned', $assigned->status);

        // Another kadiv (not assigner) or FO gets 403
        $this->actingAs($kadiv2)
            ->delete(route('e-learning-karyawan.assignments.destroy', $assigned))
            ->assertForbidden();
        $this->actingAs($fo)
            ->delete(route('e-learning-karyawan.assignments.destroy', $assigned))
            ->assertForbidden();

        // Assigner (kadiv1) can cancel while status = assigned
        $this->actingAs($kadiv1)
            ->delete(route('e-learning-karyawan.assignments.destroy', $assigned))
            ->assertRedirect(route('e-learning-karyawan.assignments.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('e_learning_assignments', ['id' => $assigned->id]);

        // Re-assign and mark in_progress -> HR cannot cancel once learner started
        $this->actingAs($kadiv1)->post(route('e-learning-karyawan.assignments.store'), [
            'module_id' => $module->id,
            'user_ids' => [$fo->id],
        ])->assertRedirect();

        $started = ELearningAssignment::where('user_id', $fo->id)->firstOrFail();
        $started->update(['status' => 'in_progress', 'material_opened_at' => now()]);

        $this->actingAs($hr)
            ->delete(route('e-learning-karyawan.assignments.destroy', $started))
            ->assertSessionHasErrors('assignment');

        $this->assertDatabaseHas('e_learning_assignments', ['id' => $started->id]);
    }
}
