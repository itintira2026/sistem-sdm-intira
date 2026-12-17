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
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase6CCsvExportTest extends TestCase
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

    private function makeUser(string $username, string $role, ?Branch $branch = null, ?Division $division = null): User
    {
        $user = User::create([
            'name' => ucwords(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
            'division_id' => $division?->id,
        ]);
        $user->assignRole($role);
        if ($branch) {
            $user->branches()->attach($branch->id, ['is_manager' => false, 'is_active' => true]);
        }

        return $user;
    }

    public function test_all_five_csv_export_paths_stream_utf8_bom_filter_periode_and_enforce_rbac(): void
    {
        $divOps = Division::create(['name' => 'Operasional', 'code' => 'ops-6c']);
        $divFin = Division::create(['name' => 'Keuangan', 'code' => 'fin-6c']);

        $branchA = Branch::create(['name' => 'Cabang Csv A', 'code' => 'CSVA', 'timezone' => 'Asia/Makassar', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'Cabang Csv B', 'code' => 'CSVB', 'timezone' => 'Asia/Makassar', 'is_active' => true]);

        $hr = $this->makeUser('hr_csv', 'hr');
        $korwilA = $this->makeUser('korwil_csv_a', 'korwil', $branchA);
        $foA = $this->makeUser('fo_csv_alpha', 'fo', $branchA);
        $foB = $this->makeUser('fo_csv_beta', 'fo', $branchB);

        $publicMod = ELearningModule::create([
            'title' => 'Modul Publik CSV',
            'slug' => 'modul-publik-csv',
            'content_type' => 'assessment_only',
            'division_id' => $divOps->id,
            'owner_role' => 'hr',
            'is_public_library' => true,
            'is_active' => true,
        ]);
        $privateMod = ELearningModule::create([
            'title' => 'Modul Privat CSV',
            'slug' => 'modul-privat-csv',
            'content_type' => 'assessment_only',
            'division_id' => $divFin->id,
            'owner_role' => 'hr',
            'is_public_library' => false,
            'is_active' => true,
        ]);

        $course = ELearningCourse::create([
            'title' => 'Event CSV Nasional',
            'target_role' => 'fo',
            'status' => 'published',
            'owner_role' => 'hr',
            'created_by' => $hr->id,
        ]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $divOps->id, 'is_completed' => true]);
        ELearningCourseDivision::create(['course_id' => $course->id, 'division_id' => $divFin->id, 'is_completed' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $publicMod->id, 'division_id' => $divOps->id, 'sort_order' => 1, 'is_mandatory' => true]);
        ELearningCourseItem::create(['course_id' => $course->id, 'module_id' => $privateMod->id, 'division_id' => $divFin->id, 'sort_order' => 2, 'is_mandatory' => true]);

        $decDate = Carbon::create(2026, 12, 10, 10, 0, 0, config('app.timezone'));
        $novDate = Carbon::create(2026, 11, 10, 10, 0, 0, config('app.timezone'));

        // Course assignment for FO A in Dec 2026
        $courseAssignA = ELearningAssignment::create([
            'user_id' => $foA->id,
            'participant_name_snapshot' => $foA->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branchA->name,
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_name_snapshot' => $hr->name,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branchA->id,
            'assigned_at' => $decDate,
            'completed_at' => $decDate->copy()->addDay(),
            'final_score' => 88,
            'status' => 'passed',
            'certificate_code' => 'CERT-INTIRA-2026-CSV001',
        ]);
        ELearningAssignment::create([
            'user_id' => $foA->id,
            'participant_name_snapshot' => $foA->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branchA->name,
            'parent_assignment_id' => $courseAssignA->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $publicMod->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branchA->id,
            'assigned_at' => $decDate,
            'completed_at' => $decDate->copy()->addHour(),
            'final_score' => 92,
            'status' => 'passed',
        ]);
        ELearningAssignment::create([
            'user_id' => $foA->id,
            'participant_name_snapshot' => $foA->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branchA->name,
            'parent_assignment_id' => $courseAssignA->id,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $privateMod->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branchA->id,
            'assigned_at' => $decDate,
            'completed_at' => $decDate->copy()->addHours(2),
            'final_score' => 84,
            'status' => 'passed',
        ]);

        // Course assignment for FO B in Nov 2026
        ELearningAssignment::create([
            'user_id' => $foB->id,
            'participant_name_snapshot' => $foB->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branchB->name,
            'assignable_type' => ELearningCourse::class,
            'assignable_id' => $course->id,
            'assignment_sequence' => 1,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_name_snapshot' => $hr->name,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branchB->id,
            'assigned_at' => $novDate,
            'completed_at' => $novDate->copy()->addDay(),
            'final_score' => 75,
            'status' => 'failed',
        ]);

        // Standalone module assignment for FO A in Nov 2026 (tests periode=2026-11 vs 2026-12)
        ELearningAssignment::create([
            'user_id' => $foA->id,
            'participant_name_snapshot' => $foA->name,
            'participant_role_snapshot' => 'fo',
            'participant_branch_snapshot' => $branchA->name,
            'assignable_type' => ELearningModule::class,
            'assignable_id' => $publicMod->id,
            'assignment_sequence' => 2,
            'assigned_by_user_id' => $hr->id,
            'assigned_by_role' => 'hr',
            'assigned_branch_id' => $branchA->id,
            'assigned_at' => $novDate,
            'status' => 'in_progress',
        ]);

        // UI buttons & periode pickers render
        $this->actingAs($hr)->get(route('e-learning-karyawan.courses.show', $course))
            ->assertOk()->assertSee('Export CSV Event');
        $this->actingAs($hr)->get(route('e-learning-karyawan.modules.show', $publicMod))
            ->assertOk()->assertSee('Export CSV Modul');
        $this->actingAs($hr)->get(route('e-learning-karyawan.monitoring.profile', $foA))
            ->assertOk()->assertSee('Export CSV Profil');
        $this->actingAs($hr)->get(route('e-learning-karyawan.monitoring.index'))
            ->assertOk()->assertSee('CSV Ringkasan')->assertSee('CSV Rincian');

        // PATH 1: Course CSV (HR sees dynamic division columns + periode filtering; Korwil scoped to Branch A; FO 403)
        $courseCsv = $this->actingAs($hr)
            ->get(route('e-learning-karyawan.courses.export-csv', [$course, 'periode' => '2026-12']));
        $courseCsv->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $courseCsv->headers->get('Content-Type'));
        $courseBody = $courseCsv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $courseBody);
        $this->assertStringContainsString('Nilai Operasional', $courseBody);
        $this->assertStringContainsString('Nilai Keuangan', $courseBody);
        $this->assertStringContainsString('Fo Csv Alpha', $courseBody);
        $this->assertStringContainsString('CERT-INTIRA-2026-CSV001', $courseBody);
        $this->assertStringNotContainsString('Fo Csv Beta', $courseBody);

        $korwilCourseBody = $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.courses.export-csv', $course))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Fo Csv Alpha', $korwilCourseBody);
        $this->assertStringNotContainsString('Fo Csv Beta', $korwilCourseBody);

        $this->actingAs($foA)
            ->get(route('e-learning-karyawan.courses.export-csv', $course))
            ->assertForbidden();

        // PATH 2: Module CSV (HR sees Dec only when periode=2026-12; Korwil 403 on private HR module, OK on public)
        $modCsv = $this->actingAs($hr)
            ->get(route('e-learning-karyawan.modules.export-csv', [$publicMod, 'periode' => '2026-12']));
        $modCsv->assertOk();
        $modBody = $modCsv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $modBody);
        $this->assertStringContainsString('Nama Karyawan', $modBody);
        $this->assertStringContainsString('Event: Event CSV Nasional', $modBody);
        $this->assertStringNotContainsString('2026-11-10', $modBody);

        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.modules.export-csv', $publicMod))
            ->assertOk();
        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.modules.export-csv', $privateMod))
            ->assertForbidden();
        $this->actingAs($foA)
            ->get(route('e-learning-karyawan.modules.export-csv', $publicMod))
            ->assertForbidden();

        // PATH 3: Individual Employee Profile CSV (Korwil OK for Branch A FO, 403 for Branch B FO)
        $empCsv = $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.monitoring.employee-export-csv', [$foA, 'periode' => '2026-11']));
        $empCsv->assertOk();
        $empBody = $empCsv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $empBody);
        $this->assertStringContainsString('Modul Publik CSV', $empBody);
        $this->assertStringNotContainsString('Event CSV Nasional', $empBody);

        $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.monitoring.employee-export-csv', $foB))
            ->assertForbidden();
        $this->actingAs($foA)
            ->get(route('e-learning-karyawan.monitoring.employee-export-csv', $foA))
            ->assertForbidden();

        // PATH 4: Monitoring Summary CSV (1 row = 1 employee, RBAC-scoped + periode filtered)
        $sumCsv = $this->actingAs($korwilA)
            ->get(route('e-learning-karyawan.monitoring.export-csv', ['mode' => 'summary', 'periode' => '2026-12']));
        $sumCsv->assertOk();
        $sumBody = $sumCsv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $sumBody);
        $this->assertStringContainsString('Nama,Role,Cabang,"Total Tugas",Lulus,"Sedang Berjalan","Under Review",Terlambat,Gagal,"Rata-rata Nilai"', $sumBody);
        $this->assertStringContainsString('Fo Csv Alpha', $sumBody);
        $this->assertStringNotContainsString('Fo Csv Beta', $sumBody);

        // PATH 5: Monitoring Detailed CSV (1 row = 1 assignment, respects filters & Korwil RBAC)
        $detCsv = $this->actingAs($hr)
            ->get(route('e-learning-karyawan.monitoring.export-csv', [
                'mode' => 'detailed',
                'branch_id' => $branchB->id,
                'periode' => '2026-11',
            ]));
        $detCsv->assertOk();
        $detBody = $detCsv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $detBody);
        $this->assertStringContainsString('Fo Csv Beta', $detBody);
        $this->assertStringNotContainsString('Fo Csv Alpha', $detBody);

        $this->actingAs($foA)
            ->get(route('e-learning-karyawan.monitoring.export-csv', ['mode' => 'summary']))
            ->assertForbidden();

        // Invalid periode format fails validation
        $this->actingAs($hr)
            ->get(route('e-learning-karyawan.monitoring.export-csv', ['mode' => 'summary', 'periode' => '2026-13']))
            ->assertSessionHasErrors('periode');
    }
}
