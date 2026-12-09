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
use App\Models\User;
use App\Services\ELearning\ELearningPermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase5MonitoringAndCleanupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        Storage::fake('local');

        foreach ([
            '0001_01_01_000000_create_users_table.php', '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php', '2026_09_21_100939_add_division_id_to_users_table.php',
            '2026_02_24_132033_create_e_learning_karyawans_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('branches', function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('phone')->default('0800'); $table->text('address')->default('Alamat Uji');
            $table->string('code')->unique(); $table->string('timezone')->default('Asia/Makassar'); $table->string('longitude')->nullable();
            $table->string('latitude')->nullable(); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('branch_users', function (Blueprint $table): void {
            $table->id(); $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete(); $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_manager')->default(false); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        foreach (range(1, 11) as $i) {
            $name = [1=>'modules',2=>'courses',3=>'course_divisions',4=>'course_items',5=>'assessments',6=>'questions',7=>'question_options',8=>'assignments',9=>'attempts',10=>'attempt_answers',11=>'watch_logs'][$i];
            (require database_path(sprintf('migrations/2026_12_03_%06d_create_e_learning_%s_table.php', $i, $name)))->up();
        }
        (require database_path('migrations/2026_12_05_000001_add_best_post_test_score_to_e_learning_assignments_table.php'))->up();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (ELearningPermissionService::ALL_ROLES as $role) Role::findOrCreate($role, 'web');
    }

    private function user(string $username, string $role, ?Division $division = null, bool $active = true): User
    {
        $user = User::create([
            'name' => ucwords(str_replace('_', ' ', $username)), 'username' => $username,
            'email' => $username.'@example.test', 'password' => bcrypt('password'),
            'is_active' => $active, 'division_id' => $division?->id,
        ]);
        $user->assignRole($role);
        return $user;
    }

    private function branch(string $name, string $code, string $timezone = 'Asia/Jakarta', bool $active = true): Branch
    {
        return Branch::create(['name'=>$name,'code'=>$code,'timezone'=>$timezone,'is_active'=>$active]);
    }

    private function assign(User $target, ELearningModule $module, string $status = 'assigned', ?Branch $branch = null, ?User $assigner = null, array $extra = []): ELearningAssignment
    {
        return ELearningAssignment::create(array_merge([
            'user_id'=>$target->id,
            'participant_name_snapshot'=>$target->name,
            'participant_role_snapshot'=>$target->getRoleNames()->first() ?? 'fo',
            'participant_branch_snapshot'=>$branch?->name,
            'assignable_type'=>ELearningModule::class,
            'assignable_id'=>$module->id,
            'assignment_sequence'=>1,
            'module_version'=>$module->version ?? 1,
            'assigned_by_user_id'=>$assigner?->id,
            'assigned_by_name_snapshot'=>$assigner?->name,
            'assigned_by_role'=>$assigner?->getRoleNames()->first() ?? 'hr',
            'assigned_branch_id'=>$branch?->id,
            'assigned_at'=>now()->subDays(3),
            'status'=>$status,
        ], $extra));
    }

    private function module(string $title, ?Division $division = null, ?string $filePath = null): ELearningModule
    {
        return ELearningModule::create([
            'title'=>$title,'slug'=>strtolower(str_replace(' ', '-', $title)).'-'.random_int(1,999999),'version'=>1,
            'division_id'=>$division?->id,'content_type'=>$filePath ? 'pdf' : 'assessment_only',
            'file_path'=>$filePath,'owner_role'=>'hr','is_active'=>true,
        ]);
    }

    public function test_manager_and_korwil_monitor_only_active_subordinates_in_their_branches(): void
    {
        $branchA = $this->branch('Cabang A', 'A-01');
        $branchB = $this->branch('Cabang B', 'B-01');
        $manager = $this->user('manager_a', 'manager');
        $manager->branches()->attach($branchA->id, ['is_manager'=>true,'is_active'=>true]);
        $localFo = $this->user('fo_local', 'fo');
        $localFo->branches()->attach($branchA->id, ['is_manager'=>false,'is_active'=>true]);
        $outsideFo = $this->user('fo_outside', 'fo');
        $outsideFo->branches()->attach($branchB->id, ['is_manager'=>false,'is_active'=>true]);
        $inactiveFo = $this->user('fo_inactive', 'fo', null, false);
        $inactiveFo->branches()->attach($branchA->id, ['is_manager'=>false,'is_active'=>true]);
        $module = $this->module('Module Branch Scope');
        $this->assign($manager, $module, 'in_progress', $branchA, $manager);
        $this->assign($localFo, $module, 'in_progress', $branchA, $manager);
        $this->assign($outsideFo, $module, 'in_progress', $branchB, $manager);
        $this->assign($inactiveFo, $module, 'in_progress', $branchA, $manager);

        $this->actingAs($manager)->get(route('e-learning-karyawan.monitoring.index'))
            ->assertOk()->assertSee('Fo Local')->assertDontSee('Fo Outside')->assertDontSee('Fo Inactive')
            ->assertDontSee('value="manager"')->assertDontSee('Direktur Utama')->assertDontSee('HR');
        $this->get(route('e-learning-karyawan.monitoring.profile', $localFo))->assertOk();
        $this->get(route('e-learning-karyawan.monitoring.profile', $outsideFo))->assertForbidden();

        $korwil = $this->user('korwil_a', 'korwil');
        $korwil->branches()->attach($branchA->id, ['is_manager'=>false,'is_active'=>true]);
        $manager->branches()->attach($branchA->id, ['is_manager'=>true,'is_active'=>true]);
        $this->actingAs($korwil)->get(route('e-learning-karyawan.monitoring.index'))
            ->assertOk()->assertSee('Fo Local')->assertSee('Manager A')->assertDontSee('Fo Outside')
            ->assertSee('value="fo"', false)->assertSee('value="manager"', false)->assertDontSee('value="hr"', false);
    }

    public function test_read_only_head_office_roles_see_field_team_and_snapshots_for_deleted_users(): void
    {
        $divisionA = Division::create(['name'=>'Operasional','code'=>'ops']);
        $divisionB = Division::create(['name'=>'Finance','code'=>'fin']);
        $ops = $this->user('staf_ops', 'staff', $divisionA);
        $finance = $this->user('staf_finance', 'finance', $divisionB);
        $module = $this->module('Cross Division Learning', $divisionA);
        $hrEmployee = $this->user('hr_employee', 'hr');
        $this->assign($ops, $module, 'passed', null, null, ['completed_at'=>now(),'final_score'=>92]);
        $this->assign($hrEmployee, $module, 'in_progress');
        ELearningAssignment::create([
            'user_id'=>null,'participant_name_snapshot'=>'Snapshot Peserta Terhapus','participant_role_snapshot'=>'fo',
            'participant_branch_snapshot'=>'Cabang Arsip','assignable_type'=>ELearningModule::class,'assignable_id'=>$module->id,
            'assignment_sequence'=>1,'module_version'=>1,'assigned_by_user_id'=>$finance->id,'assigned_by_role'=>'hr','assigned_at'=>now(),'status'=>'failed',
        ]);

        $this->actingAs($finance)->get(route('e-learning-karyawan.monitoring.index'))
            ->assertOk()->assertDontSee('Staf Ops')->assertSee('Snapshot Peserta Terhapus')->assertDontSee('Hr Employee')
            ->assertSee('Area Manager (AM)')->assertSee('Korwil')->assertDontSee('Direktur Utama')->assertDontSee('value="hr"');
        $snapshotAssignment = ELearningAssignment::query()->whereNull('user_id')->firstOrFail();
        $this->assertFalse(app(ELearningPermissionService::class)->canResetAttempt($finance, $snapshotAssignment));
        $this->get(route('e-learning-karyawan.monitoring.export'))->assertOk()->assertDownload('monitoring-e-learning.xlsx');
        $this->get(route('e-learning-karyawan.monitoring.index', ['division_id'=>$divisionB->id]))
            ->assertOk()->assertDontSee('Cross Division Learning');
    }

    public function test_monitor_filters_apply_dynamic_overdue_division_korwil_and_search_and_xlsx_export(): void
    {
        $divA = Division::create(['name'=>'Operasional','code'=>'ops']);
        $divB = Division::create(['name'=>'Keuangan','code'=>'keu']);
        $branchA = $this->branch('Cabang Utara', 'UTR-01');
        $branchB = $this->branch('Cabang Selatan', 'SLT-01');
        $korwil = $this->user('korwil_filter', 'korwil');
        $korwil->branches()->attach($branchA->id, ['is_manager'=>false,'is_active'=>true]);
        $hr = $this->user('hr_filter', 'hr');
        $foA = $this->user('fo_north', 'fo');
        $foA->branches()->attach($branchA->id, ['is_manager'=>false,'is_active'=>true]);
        $foB = $this->user('fo_south', 'fo');
        $foB->branches()->attach($branchB->id, ['is_manager'=>false,'is_active'=>true]);
        $moduleA = $this->module('Overdue Northern Module', $divA);
        $moduleB = $this->module('Passed Southern Module', $divB);
        $this->assign($foA, $moduleA, 'in_progress', $branchA, $hr, ['due_date'=>now()->subHour()]);
        $this->assign($foB, $moduleB, 'passed', $branchB, $hr, ['due_date'=>now()->subDay(),'completed_at'=>now()]);

        $this->actingAs($hr)->get(route('e-learning-karyawan.monitoring.index', ['status'=>'overdue']))
            ->assertOk()->assertSee('Fo North')->assertDontSee('Fo South');
        $this->get(route('e-learning-karyawan.monitoring.index', ['korwil_id'=>$korwil->id]))
            ->assertOk()->assertSee('Fo North')->assertDontSee('Fo South');
        $this->get(route('e-learning-karyawan.monitoring.index', ['division_id'=>$divB->id,'search'=>'Passed']))
            ->assertOk()->assertSee('Passed Southern Module')->assertDontSee('Overdue Northern Module');
        $this->get(route('e-learning-karyawan.monitoring.export', ['status'=>'overdue']))
            ->assertOk()->assertDownload('monitoring-e-learning.xlsx');
    }

    public function test_employee_profile_has_scores_attempts_watch_log_replay_and_authorized_reset(): void
    {
        $division = Division::create(['name'=>'Operasional','code'=>'ops']);
        $branch = $this->branch('Cabang Profile', 'PRF-01');
        $kadiv = $this->user('kadiv_profile', 'kadiv', $division);
        $manager = $this->user('manager_assigner', 'manager');
        $fo = $this->user('fo_profile', 'fo');
        $fo->branches()->attach($branch->id, ['is_manager'=>false,'is_active'=>true]);
        $module = $this->module('Profile Module', $division);
        $assignment = $this->assign($fo, $module, 'failed', $branch, $kadiv, [
            'assignment_sequence'=>2,'module_version'=>3,'attempt_count'=>2,'pre_test_score'=>70,
            'pg_score'=>60,'essay_score'=>80,'final_score'=>65,'due_date'=>now()->subDay(),
        ]);
        $assessment = ELearningAssessment::create(['module_id'=>$module->id,'type'=>'post_test','passing_grade'=>80,'max_attempts'=>2,'is_active'=>true]);
        $question = ELearningQuestion::create(['assessment_id'=>$assessment->id,'question_type'=>'multiple_choice','question_text'=>'Prompt','points'=>10,'sort_order'=>1,'is_active'=>true]);
        ELearningAttempt::create(['assignment_id'=>$assignment->id,'assessment_id'=>$assessment->id,'attempt_number'=>1,'started_at'=>now()->subDays(2),'submitted_at'=>now()->subDays(2),'pg_score'=>60,'essay_score'=>80,'total_score'=>65,'status'=>'failed']);
        foreach ([
            [now()->subDays(3), now()->subDays(3)->addMinutes(2), 120, true],
            [now()->subDays(2), now()->subDays(2)->addMinutes(1), 60, false],
            [now()->subDay(), now()->subDay()->addMinutes(5), 300, true],
        ] as [$start, $end, $duration, $complete]) {
            $assignment->watchLogs()->create(['started_at'=>$start,'ended_at'=>$end,'duration_seconds'=>$duration,'is_completed_session'=>$complete]);
        }

        $this->actingAs($kadiv)->get(route('e-learning-karyawan.monitoring.profile', $fo))
            ->assertOk()->assertSee('Penugasan #2')->assertSee('Materi v3')
            ->assertSee('Skor Esai / File')->assertSee('Attempt #1')
            ->assertSee('Hidden Video Watch Log · Replay 1')->assertSee('00:05:00')
            ->assertSee('+ Tambah Percobaan');
        $managerAssigned = $this->assign($fo, $module, 'failed', $branch, $manager, [
            'assignment_sequence'=>3,
            'attempt_count'=>2,
        ]);
        $this->assertTrue(app(ELearningPermissionService::class)->canResetAttempt($manager, $managerAssigned));
        $this->post(route('e-learning-karyawan.assignments.reset-attempt', $assignment))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('e_learning_assignments', ['id'=>$assignment->id,'status'=>'remedial','attempt_count'=>2,'reset_count'=>1]);

        $learnerResponse = $this->actingAs($fo)->get(route('e-learning-karyawan.monitoring.profile', $fo));
        $learnerResponse->assertForbidden();
        $this->assertDatabaseHas('e_learning_watch_logs', ['assignment_id'=>$assignment->id,'duration_seconds'=>300]);
    }

    public function test_cleanup_is_superadmin_only_and_never_deletes_active_or_unfinished_references(): void
    {
        $target = $this->user('cleanup_target', 'fo');
        $admin = $this->user('cleanup_admin', 'superadmin');
        $active = $this->module('Active Pdf', null, 'e-learning/modules/active.pdf');
        $safeInactive = $this->module('Inactive Safe Pdf', null, 'e-learning/modules/safe.pdf');
        $safeInactive->update(['is_active'=>false]);
        $unfinishedModule = $this->module('Unfinished Pdf', null, 'e-learning/modules/unfinished.pdf');
        $unfinishedModule->update(['is_active'=>false]);
        $active->update(['is_active'=>true]);
        foreach (['e-learning/modules/active.pdf','e-learning/modules/safe.pdf','e-learning/modules/unfinished.pdf','e-learning/modules/orphan.pdf'] as $path) {
            Storage::disk('local')->put($path, 'private-file-data');
        }
        $pendingAssignment = $this->assign($target, $unfinishedModule, 'in_progress');
        $safeAssignment = $this->assign($target, $safeInactive, 'passed');

        $fileAssessment = ELearningAssessment::create(['module_id'=>$active->id,'type'=>'post_test','passing_grade'=>80,'max_attempts'=>2,'is_active'=>true]);
        $fileQuestion = ELearningQuestion::create(['assessment_id'=>$fileAssessment->id,'question_type'=>'file_upload','question_text'=>'Upload','points'=>10,'sort_order'=>1,'is_active'=>true]);
        $answerPassedAssignment = $this->assign($target, $active, 'passed', null, null, ['assignment_sequence'=>2]);
        $answerPendingAssignment = $this->assign($target, $active, 'remedial', null, null, ['assignment_sequence'=>3]);
        $passedAttempt = ELearningAttempt::create(['assignment_id'=>$answerPassedAssignment->id,'assessment_id'=>$fileAssessment->id,'attempt_number'=>1,'started_at'=>now()->subDay(),'submitted_at'=>now(),'status'=>'passed']);
        $pendingAttempt = ELearningAttempt::create(['assignment_id'=>$answerPendingAssignment->id,'assessment_id'=>$fileAssessment->id,'attempt_number'=>1,'started_at'=>now()->subDay(),'submitted_at'=>now(),'status'=>'failed']);
        ELearningAttemptAnswer::create(['attempt_id'=>$passedAttempt->id,'question_id'=>$fileQuestion->id,'file_path'=>'e-learning/answers/completed.pdf']);
        ELearningAttemptAnswer::create(['attempt_id'=>$pendingAttempt->id,'question_id'=>$fileQuestion->id,'file_path'=>'e-learning/answers/pending.pdf']);
        Storage::disk('local')->put('e-learning/answers/completed.pdf', 'completed');
        Storage::disk('local')->put('e-learning/answers/pending.pdf', 'pending');

        $this->actingAs($target)->get(route('superadmin.e-learning-lampiran.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('superadmin.e-learning-lampiran.index'))
            ->assertOk()->assertSee('active.pdf')->assertSee('unfinished.pdf')->assertSee('completed.pdf');
        $this->post(route('superadmin.e-learning-lampiran.purge'), ['paths'=>[
            'e-learning/modules/safe.pdf','e-learning/modules/orphan.pdf','e-learning/answers/completed.pdf',
            'e-learning/modules/active.pdf','e-learning/modules/unfinished.pdf','e-learning/answers/pending.pdf',
        ]])->assertRedirect()->assertSessionHas('success');

        Storage::disk('local')->assertMissing('e-learning/modules/safe.pdf');
        Storage::disk('local')->assertMissing('e-learning/modules/orphan.pdf');
        Storage::disk('local')->assertMissing('e-learning/answers/completed.pdf');
        Storage::disk('local')->assertExists('e-learning/modules/active.pdf');
        Storage::disk('local')->assertExists('e-learning/modules/unfinished.pdf');
        Storage::disk('local')->assertExists('e-learning/answers/pending.pdf');
        $this->assertDatabaseHas('e_learning_assignments', ['id'=>$pendingAssignment->id,'status'=>'in_progress']);
        $this->assertDatabaseHas('e_learning_assignments', ['id'=>$safeAssignment->id,'status'=>'passed']);
        $this->assertDatabaseHas('e_learning_attempt_answers', ['id'=>1,'file_path'=>'e-learning/answers/completed.pdf']);
    }
}
