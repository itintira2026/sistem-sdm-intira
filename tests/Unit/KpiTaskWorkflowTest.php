<?php

namespace Tests\Unit;

use App\Models\Division;
use App\Models\KpiComposition;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskEntry;
use App\Models\User;
use App\Services\KpiCompositionService;
use App\Services\Scoring\KpiCalculator;
use App\Services\TaskValidationService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Isolated integration fixtures: only migrate the subsystem under test, never the local database. */
class KpiTaskWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', config('database.default'));
        Carbon::setTestNow('2026-11-13 10:00:00');
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php',
            '2026_09_21_100939_add_division_id_to_users_table.php',
            '2026_09_22_102528_create_tasks_table.php',
            '2026_09_22_102802_create_task_assignees_table.php',
            '2026_09_22_102820_create_task_entries_table.php',
            '2026_09_22_103006_create_task_attachments_table.php',
            '2026_09_22_103426_create_task_status_logs_table.php',
            '2026_09_22_103912_add_final_percentage_to_task_assignees_table.php',
            '2026_09_22_103959_create_user_monthly_kpi_table.php',
            '2026_09_27_171356_add_task_assignee_id_to_task_status_logs.php',
            '2026_09_28_155446_add_unit_type_to_tasks_table.php',
            '2026_09_29_070902_add_removal_fields_to_task_assignees_table.php',
            '2026_10_08_123418_add_file_size_to_task_attachments_table.php',
            '2026_11_02_142306_create_kpi_result_snapshots_table.php',
            '2026_11_13_000001_add_kpi_compositions_and_task_input_policy.php',
            '2026_11_19_000001_add_numeric_scoring_to_tasks.php',
            '2026_11_21_000001_add_task_delegations.php',
            '2027_01_02_000001_add_text_tracking_mode_to_tasks_and_task_entries.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('branch_users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('user_id');
            $t->boolean('is_manager')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        DB::table('branches')->insert(['id' => 1, 'name' => 'A']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['fo', 'manager', 'korwil', 'staff', 'kadiv', 'superadmin', 'ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $name, array $roles): User
    {
        $u = User::create(['name' => $name, 'username' => $name, 'email' => $name.'@test.local', 'password' => 'test', 'is_active' => true]);
        foreach ($roles as $r) {
            $u->assignRole(Role::findOrCreate($r, 'web'));
        }
        DB::table('branch_users')->insert(['user_id' => $u->id, 'branch_id' => 1, 'is_manager' => in_array('manager', $roles), 'is_active' => true]);

        return $u;
    }

    private function entry(User $owner, string $mode = 'self', string $tracking = 'checklist', ?Division $division = null): TaskEntry
    {
        $task = Task::create(['title' => 'Test task', 'tracking_mode' => $tracking, 'unit_type' => 'number', 'has_weight' => true,
            'repeat_mode' => 'once', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'active',
            'input_by' => $mode, 'attachment_policy' => 'optional', 'division_scope' => $division?->id]);
        $a = TaskAssignee::create(['task_id' => $task->id, 'user_id' => $owner->id, 'individual_target' => 100, 'weight_percent' => 10]);

        return TaskEntry::create(['task_assignee_id' => $a->id, 'validation_status' => 'pending']);
    }


    private function weightFixture(int $count = 2): array
    {
        $division = Division::create(['name'=>'Finance plan','code'=>'finance']);
        $actor = $this->user('plan-kadiv',['kadiv']);
        $actor->update(['division_id'=>$division->id]);
        KpiComposition::create(['subject_key'=>'role:fo','period_month'=>'2026-11-01','division'=>'finance','task_percent'=>20]);
        $task = Task::create(['title'=>'Old plan task','tracking_mode'=>'numeric','unit_type'=>'number','has_weight'=>true,'repeat_mode'=>'once',
            'period_start'=>'2026-11-01','period_end'=>'2026-11-10','division_scope'=>$division->id,'default_weight'=>20,'status'=>'active']);
        $people = collect();
        for ($i=0;$i<$count;$i++) {
            $person=$this->user('plan-fo-'.$i,['fo']);
            $a=TaskAssignee::create(['task_id'=>$task->id,'user_id'=>$person->id,'weight_percent'=>20,'individual_target'=>100]);
            TaskEntry::create(['task_assignee_id'=>$a->id,'value_number'=>80,'validation_status'=>'approved','submitted_at'=>'2026-11-10 10:00:00']);
            $people->push($person);
        }
        $data=['title'=>'New plan task','tracking_mode'=>'checklist','unit_type'=>'number','repeat_mode'=>'once','kpi_month'=>'2026-11',
            'task_date'=>'2026-11-13','division_scope'=>$division->id,'input_by'=>'self','attachment_policy'=>'optional','default_weight'=>5,'assignee_ids'=>$people->pluck('id')->all()];
        return [$actor,$people,$task,$data];
    }

    private function weightPreview(User $actor, array $data): array
    {
        return $this->actingAs($actor)->postJson(route('tasks.weight-plan'),[
            'period_end'=>$data['task_date'],'division_scope'=>$data['division_scope'],'assignee_ids'=>$data['assignee_ids']
        ])->assertOk()->json();
    }

    private function weightPayload(array $preview, float $oldWeight = 15): string
    {
        $groups=[];
        foreach ($preview['groups'] as $group) {
            $groups[$group['key']]=[];
            foreach ($group['tasks'] as $task) $groups[$group['key']][$task['task_id']]=$oldWeight;
        }
        return json_encode(['fingerprint'=>$preview['fingerprint'],'groups'=>$groups]);
    }


    private function delegatedFixture(int $count = 2): array
    {
        [$kadiv,$people,$task,$data] = $this->weightFixture($count);
        $korwil = $this->user('delegated-korwil',['manager','korwil']);
        $this->actingAs($kadiv)->post(route('task-delegations.store'),['korwil_id'=>$korwil->id,'month'=>'2026-11'])->assertSessionHasNoErrors();
        $grant = \App\Models\TaskDelegation::firstOrFail();
        return [$kadiv,$korwil,$people,$task,$data,$grant];
    }

    public function test_delegation_creates_fo_tasks_and_rebalances_205_people_without_changing_other_data(): void
    {
        [$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(205);
        DB::enableQueryLog();$preview=$this->weightPreview($korwil,$data);$queries=DB::getQueryLog();DB::disableQueryLog();
        $this->assertCount(1,$preview['groups']);$this->assertCount(205,$preview['groups'][0]['members']);
        $this->assertLessThan(35,count($queries),'No query per FO in delegated preview.');
        $data['weight_plan']=$this->weightPayload($preview,15);
        $this->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $task=Task::where('title','New plan task')->firstOrFail();
        $this->assertEquals($grant->id,$task->task_delegation_id);$this->assertEquals($korwil->id,$task->created_by);
        $this->assertSame(205,$old->assignees()->where('weight_percent',15)->count());
        $this->assertSame(205,TaskEntry::where('validation_status','approved')->where('value_number',80)->count());
        $this->assertEquals(20,$old->fresh()->default_weight);
        $this->assertDatabaseHas('task_status_logs',['action'=>'weight_rebalanced','performed_by'=>$korwil->id]);
        $this->assertEquals(20,KpiComposition::where('subject_key','role:fo')->first()->task_percent);
    }

    public function test_delegation_management_ui_and_personal_weights_are_scoped_and_targets_read_only(): void
    {
        $this->withoutVite();[$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture();
        $this->actingAs($kadiv)->get(route('tasks.assigned'))->assertOk()->assertSee('Delegasi Korwil')->assertSee($korwil->name);
        $this->actingAs($korwil)->get(route('tasks.create'))->assertOk()->assertSee('Delegasi Korwil')->assertSee($people->first()->name);
        $this->get(route('tasks.assigned'))->assertOk()->assertSee('Atur Bobot Personal');
        $fo=$people->first();
        $outside=Division::create(['name'=>'Operasional','code'=>'operasional']);
        $other=$this->entry($fo,'self','numeric',$outside);
        $a=$old->assignees()->where('user_id',$fo->id)->first();
        $url=route('tasks.weight-reinput',['user'=>$fo,'month'=>'2026-11','division_scope'=>$kadiv->division_id]);
        $this->get($url)->assertOk()->assertSee('Delegasi FO')->assertViewHas('assignments',fn($rows)=>$rows->count()===1);
        $payload=['month'=>'2026-11','division_scope'=>$kadiv->division_id,'weights'=>[$a->id=>20]];
        $this->put(route('tasks.weight-reinput.update',$fo),$payload+['targets'=>[$a->id=>300]])->assertForbidden();
        $this->put(route('tasks.weight-reinput.update',$fo),$payload)->assertSessionHasNoErrors();
        $this->assertEquals(100,$a->fresh()->individual_target);$this->assertEquals(10,$other->taskAssignee->fresh()->weight_percent);
        $payload['weights'][$other->task_assignee_id]=0;
        $this->put(route('tasks.weight-reinput.update',$fo),$payload)->assertSessionHasErrors('weights');
    }

    public function test_delegation_denies_foreign_divisions_branches_roles_inactive_accounts_and_missing_composition(): void
    {
        [$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(1);
        $this->actingAs($korwil);
        foreach ([$this->user('delegate-am',['manager']),$this->user('delegate-double',['manager','korwil']),$korwil] as $person) {
            $bad=$data;$bad['assignee_ids']=[$person->id];
            $this->postJson(route('tasks.weight-plan'),['period_end'=>$data['task_date'],'division_scope'=>$data['division_scope'],'assignee_ids'=>$bad['assignee_ids']])->assertForbidden();
            $this->post(route('tasks.store'),$bad)->assertForbidden();
        }
        $fo=$people->first();$fo->update(['is_active'=>false]);
        $this->post(route('tasks.store'),$data)->assertForbidden();$fo->update(['is_active'=>true]);
        DB::table('branch_users')->where('user_id',$fo->id)->update(['is_active'=>false]);
        $this->post(route('tasks.store'),$data)->assertForbidden();DB::table('branch_users')->where('user_id',$fo->id)->update(['is_active'=>true]);
        $other=Division::create(['name'=>'HR','code'=>'hr']);$bad=$data;$bad['division_scope']=$other->id;
        $this->post(route('tasks.store'),$bad)->assertForbidden();
        KpiComposition::query()->delete();$this->post(route('tasks.store'),$data)->assertSessionHasErrors('division_scope');
        $this->assertSame(1,Task::count());
        $this->assertSame(1,TaskEntry::count()); // Original report remains; no failed task written.
    }

    public function test_delegation_stale_preview_is_rejected_after_branch_role_or_grant_changes(): void
    {
        [$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(1);
        $preview=$this->weightPreview($korwil,$data);$data['weight_plan']=$this->weightPayload($preview);
        DB::table('branches')->insert(['id'=>2,'name'=>'Second']);
        DB::table('branch_users')->insert(['user_id'=>$people->first()->id,'branch_id'=>2,'is_active'=>true,'is_manager'=>false]);
        $this->actingAs($korwil)->post(route('tasks.store'),$data)->assertSessionHasErrors('weight_plan');
        $fresh=$this->weightPreview($korwil,$data);$data['weight_plan']=$this->weightPayload($fresh);
        $this->actingAs($kadiv)->delete(route('task-delegations.destroy',$grant))->assertSessionHasNoErrors();
        $this->actingAs($korwil)->post(route('tasks.store'),$data)->assertForbidden();
        $this->actingAs($kadiv)->post(route('task-delegations.store'),['korwil_id'=>$korwil->id,'month'=>'2026-11'])->assertSessionHasNoErrors();
        $this->actingAs($korwil)->post(route('tasks.store'),$data)->assertSessionHasErrors('weight_plan');
        $people->first()->assignRole('manager');$this->post(route('tasks.store'),$data)->assertForbidden();
        $this->assertSame(1,Task::count());$this->assertEquals(20,$old->assignees()->first()->weight_percent);
    }

    public function test_delegation_does_not_grant_creator_backdoors_or_fo_evaluation_and_kadiv_can_manage_task(): void
    {
        $this->withoutVite();[$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(1);
        $old->assignees()->update(['weight_percent'=>10]);
        $this->actingAs($korwil)->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $task=Task::where('title','New plan task')->firstOrFail();$entry=$task->assignees()->first()->entries()->first();
        $this->get(route('tasks.edit',$task))->assertOk()->assertSee('Edit Keterangan Tugas');
        $this->put(route('tasks.update',$task),['title'=>'Renamed','description'=>'Notes'])->assertSessionHasNoErrors();
        $this->put(route('tasks.update',$task),['title'=>'Unsafe','default_weight'=>90])->assertForbidden();
        $this->delete(route('tasks.destroy',$task))->assertForbidden();
        $this->post(route('task-assignees.remove',$entry->task_assignee_id),['reason'=>'No'])->assertForbidden();
        $entry->update(['value_checklist'=>true,'submitted_at'=>now()]);
        $this->assertFalse(app(TaskValidationService::class)->canApprove($korwil,$entry->fresh()));
        $am=$this->user('delegated-task-am',['manager']);$this->assertTrue(app(TaskValidationService::class)->canApprove($am,$entry->fresh()));
        $this->actingAs($kadiv)->get(route('tasks.assigned'))->assertOk()->assertSee('Renamed');
        $this->put(route('tasks.update',$task),['title'=>'Kadiv revised','description'=>'Updated','division_scope'=>$kadiv->division_id])->assertSessionHasNoErrors();
        $this->delete(route('task-delegations.destroy',$grant))->assertSessionHasNoErrors();
        $this->actingAs($korwil)->put(route('tasks.update',$task),['title'=>'No longer permitted'])->assertForbidden();
        $this->assertEquals('Kadiv revised',$task->fresh()->title);$this->assertEquals('approved', $old->assignees()->first()->entries()->first()->validation_status);
    }

    public function test_delegation_four_divisions_multiple_grants_preserve_independent_budgets_and_permissions(): void
    {
        [$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(1);
        $grants=[$grant];
        foreach (['bisnis','hr','operasional'] as $code) {
            $division=Division::create(['name'=>ucfirst($code),'code'=>$code]);$issuer=$this->user('issuer-'.$code,['kadiv']);$issuer->update(['division_id'=>$division->id]);
            KpiComposition::create(['subject_key'=>'role:fo','period_month'=>'2026-11-01','division'=>$code,'task_percent'=>30]);
            $this->actingAs($issuer)->post(route('task-delegations.store'),['korwil_id'=>$korwil->id,'month'=>'2026-11'])->assertSessionHasNoErrors();
            $grants[]=\App\Models\TaskDelegation::where('division_id',$division->id)->firstOrFail();
            $new=$data;$new['division_scope']=$division->id;$new['default_weight']=30;$new['title']='Task '.$code;
            $this->actingAs($korwil)->post(route('tasks.store'),$new)->assertSessionHasNoErrors();
        }
        $this->assertSame(4,\App\Models\TaskDelegation::count());
        $this->actingAs($kadiv)->delete(route('task-delegations.destroy',$grants[1]))->assertForbidden();
        $this->actingAs($people->first())->post(route('task-delegations.store'),['korwil_id'=>$korwil->id,'month'=>'2026-11'])->assertForbidden();
        $this->assertEquals(20,$old->assignees()->first()->weight_percent);
        $this->assertEquals(90,TaskAssignee::where('task_id','!=',$old->id)->sum('weight_percent'));
    }


    public function test_delegation_branch_transfer_keeps_history_and_switches_active_management_and_am_evaluator(): void
    {
        [$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(1);$fo=$people->first();
        $amOld=$this->user('old-branch-am',['manager']);$amNew=$this->user('new-branch-am',['manager']);
        DB::table('branches')->insert(['id'=>2,'name'=>'New territory']);
        $otherKorwil=$this->user('new-territory-korwil',['manager','korwil']);
        DB::table('branch_users')->whereIn('user_id',[$otherKorwil->id,$amNew->id])->update(['branch_id'=>2]);
        $pending=$this->entry($fo);$pending->update(['value_checklist'=>true,'submitted_at'=>now()]);
        $admin=$this->user('transfer-admin',['superadmin']);
        $this->actingAs($admin)->put(route('users.update',$fo),['name'=>$fo->name,'username'=>$fo->username,'email'=>$fo->email,'role'=>'fo','branches'=>[2],'is_active'=>true])->assertSessionHasNoErrors();
        $this->assertNull($old->assignees()->first()->finalized_at);
        $this->assertSame(1,$old->assignees()->first()->entries()->count());
        $this->actingAs($korwil)->post(route('tasks.store'),$data)->assertForbidden();
        $this->assertFalse(app(TaskValidationService::class)->canApprove($amOld,$pending->fresh()));
        $this->assertTrue(app(TaskValidationService::class)->canApprove($amNew,$pending->fresh()));
        $this->actingAs($kadiv)->post(route('task-delegations.store'),['korwil_id'=>$otherKorwil->id,'month'=>'2026-11'])->assertSessionHasNoErrors();
        $this->weightPreview($otherKorwil,$data);
    }

    public function test_delegation_role_transitions_freeze_current_assignments_once_and_leave_closed_months_and_history_untouched(): void
    {
        [$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(1);$fo=$people->first();
        $old->update(['numeric_scoring'=>'proportional']);
        $past=$this->entry($fo,'self','numeric');$past->taskAssignee->task->update(['period_start'=>'2026-10-01','period_end'=>'2026-10-31']);
        $locked=$this->entry($fo,'self','numeric');$locked->taskAssignee->task->update(['period_start'=>'2026-12-01','period_end'=>'2026-12-31']);
        DB::table('kpi_result_snapshots')->insert(['period_month'=>'2026-12-01','role'=>'fo','user_id'=>$fo->id,'user_name'=>'Preserved','username'=>'Preserved','payload'=>'{"total":77}','finalized_at'=>now()]);
        $admin=$this->user('mutation-admin',['superadmin']);$this->actingAs($admin);
        $payload=['name'=>$fo->name,'username'=>$fo->username,'email'=>$fo->email,'role'=>'manager','branches'=>[1],'branch_managers'=>[1=>true],'is_active'=>true];
        $this->put(route('users.update',$fo),$payload)->assertSessionHasNoErrors();
        $assignment=$old->assignees()->first();$this->assertNotNull($assignment->finalized_at);$this->assertEquals(80,$assignment->final_percentage);
        $this->assertNull($past->taskAssignee->fresh()->finalized_at);$this->assertNull($locked->taskAssignee->fresh()->finalized_at);
        $this->assertDatabaseHas('kpi_result_snapshots',['payload'=>'{"total":77}']);
        $payload['role']='fo';$payload['branch_managers']=[];
        $this->put(route('users.update',$fo),$payload)->assertSessionHasNoErrors();
        $this->assertNotNull($assignment->fresh()->finalized_at);$this->assertEquals(80,$assignment->fresh()->final_percentage);
        $this->assertSame(1,DB::table('task_status_logs')->where('task_assignee_id',$assignment->id)->where('action','frozen_due_to_mutation')->count());
        $this->assertSame(1,$assignment->entries()->count());
        $this->postJson(route('tasks.weight-plan'),['period_end'=>$data['task_date'],'division_scope'=>$kadiv->division_id,'assignee_ids'=>[$fo->id]])->assertOk();
    }

    public function test_delegation_revoke_on_korwil_or_grantor_role_change_and_inactivity_does_not_erase_pending_reports(): void
    {
        [$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(1);$fo=$people->first();
        $admin=$this->user('revoke-admin',['superadmin']);$this->actingAs($admin);
        $this->put(route('kpi-roles.update',$korwil),['structural_role'=>'','korwil'=>false])->assertSessionHasNoErrors();
        $this->assertNotNull($grant->fresh()->revoked_at);
        $this->put(route('kpi-roles.update',$korwil),['structural_role'=>'','korwil'=>true])->assertSessionHasNoErrors();
        $this->actingAs($korwil)->post(route('tasks.store'),$data)->assertForbidden();
        $this->actingAs($kadiv)->post(route('task-delegations.store'),['korwil_id'=>$korwil->id,'month'=>'2026-11'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('kpi-roles.update',$kadiv),['structural_role'=>'staff','division_id'=>$kadiv->division_id])->assertSessionHasNoErrors();
        $this->assertNotNull($grant->fresh()->revoked_at);
        $pending=$this->entry($fo);$pending->update(['value_checklist'=>false,'submitted_at'=>now()]);
        $this->patch(route('users.deactivate',$fo))->assertSessionHasNoErrors();
        $this->assertFalse($fo->fresh()->is_active);$this->assertNull($pending->taskAssignee->fresh()->finalized_at);
        $this->assertSame('pending',$pending->fresh()->validation_status);
        $am=$this->user('inactive-report-am',['manager']);$this->assertTrue(app(TaskValidationService::class)->canApprove($am,$pending->fresh()));
    }

    public function test_delegation_final_month_expiry_and_failed_assignment_keep_grant_and_weights_consistent(): void
    {
        [$kadiv,$korwil,$people,$old,$data,$grant]=$this->delegatedFixture(2);
        $preview=$this->weightPreview($korwil,$data);$data['weight_plan']=$this->weightPayload($preview);
        $failFor=$people->last()->id;
        TaskAssignee::creating(function ($a) use ($old,$failFor) {if($a->task_id!==$old->id && $a->user_id===$failFor) throw new \RuntimeException('Delegated rollback');});
        $this->withoutExceptionHandling();
        try {$this->post(route('tasks.store'),$data);$this->fail('Expected rollback');}
        catch(\RuntimeException $e){$this->assertSame('Delegated rollback',$e->getMessage());}
        finally {TaskAssignee::flushEventListeners();$this->withExceptionHandling();}
        $this->assertSame(1,Task::count());$this->assertSame(2,$old->assignees()->where('weight_percent',20)->count());
        $this->assertSame(0,DB::table('task_status_logs')->where('action','weight_rebalanced')->count());
        DB::table('kpi_result_snapshots')->insert(['period_month'=>'2026-11-01','role'=>'fo','user_id'=>$people->first()->id,'user_name'=>'Final','username'=>'Final','payload'=>'{}','finalized_at'=>now()]);
        $this->post(route('tasks.store'),$data)->assertSessionHasErrors('month');
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->post(route('tasks.store'),$data)->assertSessionHasErrors('month'); // Final month remains protected.
        DB::table('kpi_result_snapshots')->delete();
        $this->post(route('tasks.store'),$data)->assertForbidden(); // Expired month grant.
    }

    public function test_bulk_weight_plan_groups_205_people_and_only_changes_selected_assignments_with_audit(): void
    {
        [$actor,$people,$old,$data]=$this->weightFixture(206);
        $data['assignee_ids']=array_slice($data['assignee_ids'],0,205);
        DB::enableQueryLog();
        $preview=$this->weightPreview($actor,$data);
        $queries=DB::getQueryLog();DB::disableQueryLog();
        $this->assertCount(1,$preview['groups']);$this->assertCount(205,$preview['groups'][0]['members']);
        $this->assertLessThan(22,count($queries),'Preview must batch queries instead of querying per recipient.');
        $this->assertArrayNotHasKey('_assignments',$preview['groups'][0]);
        $data['weight_plan']=$this->weightPayload($preview);
        $this->assertLessThan(500,strlen($data['weight_plan']));
        $this->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $this->assertSame(205,$old->assignees()->where('weight_percent',15)->count());
        $this->assertEquals(20,$old->fresh()->default_weight);
        $this->assertEquals(20,$old->assignees()->where('user_id',$people->last()->id)->first()->weight_percent);
        $this->assertSame(206,TaskEntry::where('validation_status','approved')->where('value_number',80)->count());
        $this->assertSame(206,$old->assignees()->where('individual_target',100)->count());
        $new=Task::where('title','New plan task')->firstOrFail();
        $this->assertSame(205,$new->assignees()->where('weight_percent',5)->count());
        $this->assertSame(205,DB::table('task_status_logs')->where('action','weight_rebalanced')->where('performed_by',$actor->id)->where('old_value','20.00')->where('new_value','15')->count());
        $this->assertStringContainsString('#'.$new->id,DB::table('task_status_logs')->value('reason'));
    }

    public function test_bulk_weight_plan_requires_all_groups_and_rejects_stale_or_forged_tasks(): void
    {
        [$actor,$people,$old,$data]=$this->weightFixture();
        $old->assignees()->where('user_id',$people->last()->id)->update(['weight_percent'=>null]);
        $preview=$this->weightPreview($actor,$data);$this->assertCount(2,$preview['groups']);
        $this->assertNull(collect($preview['groups'])->firstWhere('existing_weight',0)['tasks'][0]['weight']);
        $valid=json_decode($this->weightPayload($preview),true);
        $incomplete=$valid;array_pop($incomplete['groups']);
        $this->post(route('tasks.store'),$data+['weight_plan'=>json_encode($incomplete)])->assertSessionHasErrors('weight_plan');
        $forged=$valid;$key=array_key_first($forged['groups']);$forged['groups'][$key][99999]=0;
        $this->post(route('tasks.store'),$data+['weight_plan'=>json_encode($forged)])->assertSessionHasErrors('weight_plan');
        $old->assignees()->where('user_id',$people->first()->id)->update(['weight_percent'=>19]);
        $this->post(route('tasks.store'),$data+['weight_plan'=>json_encode($valid)])->assertSessionHasErrors('weight_plan');
        $this->assertSame(1,Task::count());$this->assertSame(0,DB::table('task_status_logs')->count());
        $preview=$this->weightPreview($actor,$data);
        $data['default_weight']='4.55';$data['weight_plan']=$this->weightPayload($preview,15.45);
        $this->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $this->assertSame(2,$old->assignees()->where('weight_percent',15.45)->count());
    }

    public function test_normal_creation_allows_under_budget_but_blocks_over_budget_and_bulk_requires_exact_total(): void
    {
        [$actor,$people,$old,$data]=$this->weightFixture();
        $this->actingAs($actor)->post(route('tasks.store'),$data)->assertSessionHasErrors('weight_plan');
        $this->assertSame(1,Task::count());
        $preview=$this->weightPreview($actor,$data);
        $this->post(route('tasks.store'),$data+['weight_plan'=>$this->weightPayload($preview,14)])->assertSessionHasErrors('weight_plan');
        $old->assignees()->update(['weight_percent'=>10]);
        $this->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $this->assertSame(2,$old->assignees()->where('weight_percent',10)->count());
    }

    public function test_bulk_plan_respects_division_roles_freezing_and_final_month(): void
    {
        [$actor,$people,$old,$data]=$this->weightFixture();
        $other=Division::create(['name'=>'HR plan','code'=>'hr']);
        $preview=$this->weightPreview($actor,$data);
        $this->postJson(route('tasks.weight-plan'),['period_end'=>$data['task_date'],'division_scope'=>$other->id,'assignee_ids'=>$data['assignee_ids']])->assertForbidden();
        $this->actingAs($people->first())->postJson(route('tasks.weight-plan'),['period_end'=>$data['task_date'],'division_scope'=>$other->id,'assignee_ids'=>$data['assignee_ids']])->assertForbidden();
        $this->post(route('tasks.store'),$data+['weight_plan'=>$this->weightPayload($preview)])->assertSessionHas('error');
        $old->assignees()->where('user_id',$people->first()->id)->update(['finalized_at'=>now()]);
        $this->actingAs($actor)->post(route('tasks.store'),$data+['weight_plan'=>$this->weightPayload($preview)])->assertSessionHasErrors('weight_plan');
        $fresh=$this->weightPreview($actor,$data);$this->assertCount(2,$fresh['groups']);
        DB::table('kpi_result_snapshots')->insert(['period_month'=>'2026-11-01','role'=>'fo','user_id'=>$people->first()->id,'user_name'=>'Test','username'=>'Test','payload'=>'{}','finalized_at'=>now()]);
        $this->post(route('tasks.store'),$data+['weight_plan'=>$this->weightPayload($fresh)])->assertSessionHasErrors('month');
        $this->assertSame(1,Task::count());
    }


    public function test_director_creation_keeps_existing_weight_flow_and_cannot_submit_bulk_plan(): void
    {
        [$kadiv,$people,$old,$data]=$this->weightFixture(1);
        $director=$this->user('plan-director',['direktur_utama']);
        TaskAssignee::create(['task_id'=>$old->id,'user_id'=>$kadiv->id,'weight_percent'=>20]);
        $data['assignee_ids']=[$kadiv->id];$data['default_weight']=90;
        $this->actingAs($director)->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $this->assertSame(2,Task::count());$this->assertEquals(20,$old->assignees()->where('user_id',$kadiv->id)->first()->weight_percent);
        $this->post(route('tasks.store'),$data+['weight_plan'=>'{"fingerprint":"forged","groups":{}}'])->assertForbidden();
        $this->assertSame(2,Task::count());
    }

    public function test_creation_and_bulk_weights_roll_back_when_last_assignment_fails(): void
    {
        [$actor,$people,$old,$data]=$this->weightFixture();
        $preview=$this->weightPreview($actor,$data);$data['weight_plan']=$this->weightPayload($preview);
        $last=$people->last()->id;
        TaskAssignee::creating(function ($assignment) use ($old,$last) {
            if ($assignment->task_id!==$old->id && $assignment->user_id===$last) throw new \RuntimeException('Synthetic last-row failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->post(route('tasks.store'),$data);$this->fail('Expected failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic last-row failure',$error->getMessage());
        } finally { TaskAssignee::flushEventListeners(); }
        $this->assertSame(1,Task::count());$this->assertSame(2,TaskAssignee::count());
        $this->assertSame(2,$old->assignees()->where('weight_percent',20)->count());
        $this->assertSame(0,DB::table('task_status_logs')->count());
    }


    public function test_weight_plan_uses_effective_roles_personal_staff_budgets_and_preserves_other_divisions(): void
    {
        [$actor,$people,$old,$data]=$this->weightFixture(1);
        $am=$this->user('plan-am',['manager']);$korwil=$this->user('plan-korwil',['manager','korwil']);
        $staff=$this->user('plan-staff',['staff']);$staff->update(['division_id'=>$actor->division_id]);
        foreach(['role:manager'=>30,'role:korwil'=>40,'user:'.$staff->id=>60] as $subject=>$budget)
            KpiComposition::create(['subject_key'=>$subject,'period_month'=>'2026-11-01','division'=>'finance','task_percent'=>$budget]);
        $data['assignee_ids']=[$people->first()->id,$am->id,$korwil->id,$staff->id];
        foreach([$am,$korwil,$staff] as $person) TaskAssignee::create(['task_id'=>$old->id,'user_id'=>$person->id,'weight_percent'=>20]);
        $preview=$this->weightPreview($actor,$data);
        $this->assertSame(['fo'=>20,'korwil'=>40,'manager'=>30,'staff'=>60],collect($preview['groups'])->pluck('budget','role')->sortKeys()->all()+[]);
        $groups=[];foreach($preview['groups'] as $g)$groups[$g['key']]=[$old->id=>$g['budget']-5];
        $this->post(route('tasks.store'),$data+['weight_plan'=>json_encode(['fingerprint'=>$preview['fingerprint'],'groups'=>$groups])])->assertSessionHasNoErrors();
        $outside=Division::create(['name'=>'Outside','code'=>'outside']);$legacy=$this->user('plan-legacy',['fo']);
        KpiComposition::query()->delete();
        $external=$this->entry($legacy,'self','numeric',$outside);$external->taskAssignee->update(['weight_percent'=>70]);
        $own=TaskAssignee::create(['task_id'=>$old->id,'user_id'=>$legacy->id,'weight_percent'=>30]);
        $data['assignee_ids']=[$legacy->id];$preview=$this->weightPreview($actor,$data);
        $this->assertEquals(30,$preview['groups'][0]['budget']);
        $this->post(route('tasks.store'),$data+['weight_plan'=>$this->weightPayload($preview,25)])->assertSessionHasNoErrors();
        $this->assertEquals(70,$external->taskAssignee->fresh()->weight_percent);$this->assertEquals(25,$own->fresh()->weight_percent);
    }

    public function test_audit_failure_rolls_back_new_task_and_already_updated_old_weights(): void
    {
        [$actor,$people,$old,$data]=$this->weightFixture();$preview=$this->weightPreview($actor,$data);
        $data['weight_plan']=$this->weightPayload($preview);$inject=true;
        DB::listen(function ($event) use (&$inject) {
            if($inject && str_contains($event->sql,'insert into "task_status_logs"')) throw new \RuntimeException('Synthetic audit failure');
        });
        $this->withoutExceptionHandling();
        try { $this->post(route('tasks.store'),$data);$this->fail('Expected failure'); }
        catch(\RuntimeException $e) { $this->assertSame('Synthetic audit failure',$e->getMessage()); }
        finally { $inject=false; }
        $this->assertSame(1,Task::count());$this->assertSame(2,TaskAssignee::count());
        $this->assertSame(2,$old->assignees()->where('weight_percent',20)->count());$this->assertSame(0,DB::table('task_status_logs')->count());
    }

    public function test_today_reports_paginate_in_database_keep_zero_false_and_do_not_confuse_approval_date(): void
    {
        Schema::create('period_working_days', function (Blueprint $t) { $t->id(); $t->date('tanggal'); $t->timestamps(); });
        $owner=$this->user('today-owner',['fo']);$other=$this->user('today-other',['fo']);
        for($i=0;$i<8;$i++) {
            $e=$this->entry($owner,$i===0?'supervisor':'self',$i%2?'numeric':'checklist');
            $e->update(['submitted_at'=>now()->subMinutes($i),'validation_status'=>$i<4?'pending':($i<6?'approved':'rejected'),$i%2?'value_number':'value_checklist'=>0]);
        }
        $blank=$this->entry($owner);$blank->taskAssignee->task->update(['repeat_mode'=>'daily_split']);$blank->update(['entry_date'=>now()]);
        $foreign=$this->entry($other);$foreign->update(['submitted_at'=>now(),'value_checklist'=>true]);
        $old=$this->entry($owner);$old->update(['submitted_at'=>now()->subDay(),'value_checklist'=>true,'validation_status'=>'approved','approved_at'=>now()]);
        $service=app(\App\Services\MyTaskTodayService::class);
        $all=$service->forOwner($owner,\Illuminate\Http\Request::create('/tugas-saya'));
        $this->assertSame(['pending'=>4,'approved'=>2,'rejected'=>2,'corrected'=>0],$all['todayCounts']);
        $this->assertSame(8,$all['todayEntries']->total());$this->assertCount(5,$all['todayEntries']->items());
        $this->assertSame('pending',$all['todayEntries']->first()->validation_status);
        $page=$service->forOwner($owner,\Illuminate\Http\Request::create('/tugas-saya?today_page=2'));
        $this->assertCount(3,$page['todayEntries']->items());
        $this->assertEmpty(array_intersect($all['todayEntries']->pluck('id')->all(),$page['todayEntries']->pluck('id')->all()));
        $filtered=$service->forOwner($owner,\Illuminate\Http\Request::create('/tugas-saya?today_status=approved'));
        $this->assertSame(2,$filtered['todayEntries']->total());$this->assertSame($all['todayCounts'],$filtered['todayCounts']);
        $this->withoutVite();$this->actingAs($owner)->get(route('tasks.my-tasks'))->assertOk()->assertSee('Status Hari Ini')->assertSee('Menunggu keputusan: 4')->assertSee('Akan Datang');
    }

    public function test_today_approved_corrected_report_shows_corrected_status_and_audit_values(): void
    {
        $owner = $this->user('corrected-today-owner', ['fo']);
        $entry = $this->entry($owner, 'self', 'numeric');
        $entry->update(['value_number' => 80, 'submitted_at' => now(), 'validation_status' => 'approved']);
        \App\Models\TaskStatusLog::record(null, $entry->id, 'corrected_by_evaluator',
            json_encode(['value_number' => 80]), json_encode(['value_number' => 72]), $owner->id, 'Angka disesuaikan dengan bukti.');
        $entry->update(['value_number' => 72]);

        $this->withoutVite()->actingAs($owner)->get(route('tasks.my-tasks'))
            ->assertOk()->assertSee('Diterima · Dikoreksi')->assertSee('angka akhir masuk ke progres tugas')->assertSee('Angka sebelumnya')
            ->assertSee('80')->assertSee('72')->assertSee('Angka disesuaikan dengan bukti.');
        $todayService = app(\App\Services\MyTaskTodayService::class);
        $this->assertSame(['pending' => 0, 'approved' => 0, 'rejected' => 0, 'corrected' => 1],
            $todayService->forOwner($owner, \Illuminate\Http\Request::create('/tugas-saya'))['todayCounts']);
        $this->assertSame(1, $todayService->forOwner($owner, \Illuminate\Http\Request::create('/tugas-saya?today_status=corrected'))['todayEntries']->total());
    }

    public function test_corrected_approved_history_shows_decision_impact_and_stays_in_accepted_filter(): void
    {
        $owner = $this->user('corrected-history-owner', ['fo']);
        $entry = $this->entry($owner, 'self', 'numeric');
        $entry->update(['value_number' => 72, 'submitted_at' => now()->subDay(), 'validation_status' => 'approved']);
        \App\Models\TaskStatusLog::record(null, $entry->id, 'corrected_by_evaluator',
            json_encode(['value_number' => 80]), json_encode(['value_number' => 72]), $owner->id, 'Disesuaikan dengan bukti.');

        $this->withoutVite()->actingAs($owner)->get(route('tasks.my-kpi', ['tab' => 'history', 'status' => 'approved']))
            ->assertOk()->assertSee('Diterima · Dikoreksi')
            ->assertSee('Cara membaca progres tugas')->assertSee('72')->assertSee('100')
            ->assertSee('Nilai ke progres tugas: 0%')->assertSee('Target belum tercapai')->assertDontSee('Hasil hitung laporan yang diterima')
            ->assertSee('Angka sebelumnya')->assertSee('Disesuaikan dengan bukti.')->assertViewHas('history', fn ($rows) => $rows->total() === 1);
    }

    public function test_my_tasks_search_and_division_filter_limit_task_board_and_today_status_together(): void
    {
        $owner = $this->user('filtering-fo', ['fo']);
        $business = Division::create(['name' => 'Bisnis', 'code' => 'bisnis']);
        $hr = Division::create(['name' => 'HR', 'code' => 'hr']);
        $businessEntry = $this->entry($owner, 'self', 'checklist', $business);
        $businessEntry->taskAssignee->task->update(['title' => 'Target Bisnis harian']);
        $businessEntry->update(['value_checklist' => true, 'submitted_at' => now(), 'validation_status' => 'pending']);
        $hrEntry = $this->entry($owner, 'self', 'checklist', $hr);
        $hrEntry->taskAssignee->task->update(['title' => 'Arsip HR']);
        $hrEntry->update(['value_checklist' => true, 'submitted_at' => now(), 'validation_status' => 'pending']);

        $this->withoutVite()->actingAs($owner)->get(route('tasks.my-tasks', [
            'task_search' => 'Target', 'task_division' => $business->id,
        ]))->assertOk()->assertSee('Target Bisnis harian')->assertDontSee('Arsip HR')
            ->assertViewHas('todayEntries', fn ($entries) => $entries->total() === 1)
            ->assertViewHas('activeAssignees', fn ($assignments) => $assignments->count() === 0);
    }


    public function test_today_daily_and_legacy_dates_follow_input_day_and_frozen_reports_stay_visible(): void
    {
        $owner=$this->user('today-date-owner',['fo']);$service=app(\App\Services\MyTaskTodayService::class);
        $daily=$this->entry($owner);$daily->taskAssignee->task->update(['repeat_mode'=>'daily_split']);
        $daily->update(['entry_date'=>now(),'value_checklist'=>false]);$daily->taskAssignee->update(['finalized_at'=>now()]);
        $oldDaily=$this->entry($owner);$oldDaily->taskAssignee->task->update(['repeat_mode'=>'daily_split']);
        $oldDaily->update(['entry_date'=>now()->subDay(),'value_checklist'=>true,'validation_status'=>'approved','approved_at'=>now()]);
        $legacy=$this->entry($owner,'self','numeric');$legacy->update(['value_number'=>0]);
        $legacyApproved=$this->entry($owner);$legacyApproved->update(['value_checklist'=>true,'validation_status'=>'approved','approved_at'=>now()]);
        $direct=$this->entry($owner,'supervisor','numeric');$direct->update(['value_number'=>0,'submitted_at'=>now(),'validation_status'=>'approved']);
        $result=$service->forOwner($owner,\Illuminate\Http\Request::create('/tugas-saya'));
        $this->assertSame(['pending'=>2,'approved'=>1,'rejected'=>0,'corrected'=>0],$result['todayCounts']);
        $this->assertSame(3,$result['todayEntries']->total());
        $policy=app(\App\Services\TaskEntryPolicy::class);
        $this->assertTrue($policy->canFill($owner,$legacy));$this->assertFalse($policy->canFill($owner,$daily));$this->assertFalse($policy->canFill($owner,$direct));
        DB::table('kpi_result_snapshots')->insert(['period_month'=>'2026-11-01','role'=>'fo','user_id'=>$owner->id,'user_name'=>'Test','username'=>'Test','payload'=>'{}','finalized_at'=>now()]);
        $locked=$service->forOwner($owner,\Illuminate\Http\Request::create('/tugas-saya'));
        $this->assertSame(3,$locked['todayEntries']->total());$this->assertSame(['2026-11'],$locked['todayLockedMonths']);
        Carbon::setTestNow('2026-12-01 10:00:00');
        $nextMonth=$service->forOwner($owner,\Illuminate\Http\Request::create('/tugas-saya'));
        $this->assertSame(0,$nextMonth['todayEntries']->total());$this->assertCount(0,$nextMonth['previousPending']);
    }

    public function test_weight_plan_missing_composition_and_month_changes_cannot_silently_rebalance(): void
    {
        [$actor,$people,$old,$data]=$this->weightFixture(1);
        $preview=$this->weightPreview($actor,$data);$plan=$this->weightPayload($preview);
        $changed=$data;$changed['kpi_month']='2026-12';$changed['task_date']='2026-12-13';
        $this->actingAs($actor)->post(route('tasks.store'),$changed+['weight_plan'=>$plan])->assertSessionHasErrors('weight_plan');
        KpiComposition::query()->update(['division'=>'hr']);
        $preview=$this->weightPreview($actor,$data);$this->assertNull($preview['groups'][0]['budget']);
        $this->post(route('tasks.store'),$data+['weight_plan'=>$this->weightPayload($preview)])->assertSessionHasErrors('weight_plan');
        $malformed=json_decode($this->weightPayload($preview),true);$key=array_key_first($malformed['groups']);
        $malformed['groups'][$key]=['0'.$old->id=>15];
        $this->post(route('tasks.store'),$data+['weight_plan'=>json_encode($malformed)])->assertSessionHasErrors('weight_plan');
        $this->assertSame(1,Task::count());
        $this->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $this->assertEquals(20,$old->assignees()->first()->weight_percent);
    }

    public function test_previous_pending_groups_by_kpi_month_excludes_frozen_final_inactive_and_keeps_ended_tasks(): void
    {
        $owner=$this->user('older-owner',['fo']);
        foreach(['2026-10-31','2026-11-01','2026-11-02','2026-11-03','2026-09-30'] as $i=>$end) {
            $e=$this->entry($owner);$e->taskAssignee->task->update(['period_end'=>$end]);
            $e->update(['submitted_at'=>'2026-10-01 10:00:00','value_checklist'=>false]);
            if($i===2)$e->taskAssignee->update(['finalized_at'=>now()]);
            if($i===3)$e->taskAssignee->task->update(['status'=>'frozen']);
        }
        DB::table('kpi_result_snapshots')->insert(['period_month'=>'2026-09-01','role'=>'fo','user_id'=>$owner->id,'user_name'=>'Test','username'=>'Test','payload'=>'{}','finalized_at'=>now()]);
        $service=app(\App\Services\MyTaskTodayService::class);
        $result=$service->forOwner($owner,\Illuminate\Http\Request::create('/tugas-saya'));
        $this->assertSame(['2026-10'=>1,'2026-11'=>1],$result['previousPending']->pluck('total','kpi_month')->map(fn($n)=>(int)$n)->all());
        Carbon::setTestNow('2026-11-14 10:00:00');
        $e=$this->entry($owner);$e->update(['submitted_at'=>'2026-11-13 10:00:00','value_number'=>0]);
        $result=$service->forOwner($owner,\Illuminate\Http\Request::create('/tugas-saya'));
        $this->assertSame(0,$result['todayEntries']->total());$this->assertEquals(2,$result['previousPending']->firstWhere('kpi_month','2026-11')->total);
    }

    public function test_documented_admin_correction_requires_reason_and_records_audit(): void
    {
        $staff=$this->user('staff-correction-guide',['staff']);
        $admin=$this->user('admin-correction-guide',['superadmin']);
        $entry=$this->entry($staff,'self','numeric');
        $entry->update(['validation_status'=>'rejected','value_number'=>40]);
        $url=route('task-entries.override.update',$entry);
        $this->actingAs($staff)->put($url,['value_number'=>100,'validation_status'=>'approved','reason'=>'Sesuai bukti'])->assertForbidden();
        $this->actingAs($admin)->put($url,['value_number'=>100,'validation_status'=>'approved'])->assertSessionHasErrors('reason');
        $this->assertSame('rejected',$entry->fresh()->validation_status);
        $this->put($url,['value_number'=>100,'validation_status'=>'approved','reason'=>'Cocok dengan bukti yang telah diperiksa'])->assertRedirect();
        $this->assertSame('approved',$entry->fresh()->validation_status);
        $this->assertEquals(100,$entry->fresh()->value_number);
        $this->assertDatabaseHas('task_status_logs',['task_entry_id'=>$entry->id,'action'=>'corrected_by_superadmin','performed_by'=>$admin->id,'reason'=>'Cocok dengan bukti yang telah diperiksa']);
    }

    public function test_proportional_creation_requires_positive_targets_and_keeps_legacy_mode(): void
    {
        $kadiv=$this->user('ratio-creator',['kadiv']); $fo=$this->user('ratio-worker',['fo']);
        $division=Division::create(['name'=>'Finance','code'=>'finance']);$kadiv->update(['division_id'=>$division->id]);
        $data=['title'=>'Target harian','tracking_mode'=>'numeric','numeric_scoring'=>'proportional','unit_type'=>'currency','repeat_mode'=>'once','kpi_month'=>'2026-11','task_date'=>'2026-11-13','division_scope'=>$division->id,'input_by'=>'self','attachment_policy'=>'optional','default_weight'=>10,'assignee_ids'=>[$fo->id]];
        $this->actingAs($kadiv)->post(route('tasks.store'),$data)->assertSessionHasErrors('individual_targets.'.$fo->id);
        $data['individual_targets']=[$fo->id=>0];
        $this->post(route('tasks.store'),$data)->assertSessionHasErrors('individual_targets.'.$fo->id);
        $data['individual_targets'][$fo->id]=1000000;
        $this->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $task=Task::firstOrFail();$this->assertSame('proportional',$task->numeric_scoring);
        $entry=$task->assignees->first()->entries->first();$entry->update(['value_number'=>800000,'validation_status'=>'approved']);
        $this->assertSame(80.0,app(\App\Services\TaskProgressService::class)->currentPercentage($entry->taskAssignee));
        unset($data['numeric_scoring']);
        $this->post(route('tasks.store'),$data)->assertSessionHasNoErrors();
        $this->assertSame('threshold',Task::latest('id')->first()->numeric_scoring);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Services\TaskEditService::class)->update($task,['numeric_scoring'=>'threshold']);
    }

    public function test_evaluator_correction_is_audited_atomic_and_never_changes_target(): void
    {
        $this->withoutVite();
        $fo=$this->user('corrected-fo',['fo']);$am=$this->user('correcting-am',['manager']);
        $entry=$this->entry($fo,'self','numeric');$entry->update(['value_number'=>800,'submitted_at'=>now()]);
        $entry->taskAssignee->task->update(['numeric_scoring'=>'proportional']);
        $context=['entry_ids'=>[$entry->id],'result'=>'approved','corrections'=>[$entry->id=>['enabled'=>1,'value_number'=>80,'reason'=>'Typo, sesuai bukti']]];
        $this->actingAs($am)->post(route('task-approve-queue.bulk-approve'),$context)->assertSessionHas('success');
        $this->assertSame('approved',$entry->fresh()->validation_status);$this->assertEquals(80,$entry->fresh()->value_number);
        $this->assertEquals(100,$entry->taskAssignee->fresh()->individual_target);
        $this->assertDatabaseHas('task_status_logs',['task_entry_id'=>$entry->id,'action'=>'corrected_by_evaluator','reason'=>'Typo, sesuai bukti']);
        $this->actingAs($fo)->get(route('tasks.show',$entry->taskAssignee->task))->assertOk()->assertSee('Typo, sesuai bukti')->assertSee('800')->assertSee('80,00%');
        $this->actingAs($am)->post(route('task-approve-queue.bulk-approve'),$context)->assertSessionHas('error');
        $this->assertSame(1,DB::table('task_status_logs')->where('action','corrected_by_evaluator')->count());
        $pending=$this->entry($fo,'self','numeric');$pending->update(['value_number'=>60]);
        $bad=['entry_ids'=>[$pending->id],'result'=>'approved','corrections'=>[$pending->id=>['enabled'=>1,'value_number'=>80,'reason'=>'']]];
        $this->post(route('task-approve-queue.bulk-approve'),$bad)->assertSessionHas('error');
        $this->assertSame('pending',$pending->fresh()->validation_status);$this->assertEquals(60,$pending->fresh()->value_number);
        DB::table('kpi_result_snapshots')->insert(['period_month'=>'2026-11-01','role'=>'fo','user_id'=>$fo->id,'user_name'=>$fo->name,'username'=>$fo->username,'payload'=>'{}','finalized_at'=>now()]);
        $bad['corrections'][$pending->id]['reason']='Sesuai bukti';
        $this->post(route('task-approve-queue.bulk-approve'),$bad)->assertSessionHas('error');
        $this->assertEquals(60,$pending->fresh()->value_number);
        $this->assertSame(1,DB::table('task_status_logs')->where('action','corrected_by_evaluator')->count());
    }

    public function test_corrections_cannot_cross_evaluator_scope_or_unselected_reports(): void
    {
        $fo=$this->user('scope-correction-fo',['fo']);$am=$this->user('scope-correction-am',['manager']);
        $entry=$this->entry($fo,'self','numeric');$entry->update(['value_number'=>70]);
        DB::table('branch_users')->where('user_id',$am->id)->delete();
        $data=['entry_ids'=>[$entry->id],'result'=>'approved','corrections'=>[$entry->id=>['enabled'=>1,'value_number'=>90,'reason'=>'Test']]];
        $this->actingAs($am)->post(route('task-approve-queue.bulk-approve'),$data)->assertSessionHas('error');
        $this->assertEquals(70,$entry->fresh()->value_number);
        $admin=$this->user('scope-correction-admin',['superadmin']);
        $data['corrections'][999]=['enabled'=>1,'value_number'=>10,'reason'=>'Other'];
        $this->actingAs($admin)->post(route('task-approve-queue.bulk-approve'),$data)->assertSessionHasErrors('corrections');
        $this->assertSame('pending',$entry->fresh()->validation_status);
    }

    public function test_assigned_superadmin_lists_other_creators_and_loads_tasks_only_on_expansion(): void
    {
        $this->withoutVite();
        $admin=$this->user('directory-admin',['superadmin']);$creator=$this->user('directory-maker',['kadiv']);$empty=$this->user('directory-empty',['kadiv']);
        $division=Division::create(['code'=>'hr','name'=>'HR']);$creator->update(['division_id'=>$division->id]);$empty->update(['division_id'=>$division->id]);
        $fo=$this->user('directory-fo',['fo']);$entry=$this->entry($fo,'self','numeric',$division);$entry->taskAssignee->task->update(['title'=>'Tugas milik Kadiv','created_by'=>$creator->id]);
        $response=$this->actingAs($admin)->get(route('tasks.assigned'))->assertOk()->assertSee('directory-maker')->assertSee('directory-empty')->assertDontSee('Tugas milik Kadiv');
        $this->assertSame($creator->id,$response->viewData('creators')->first()->id);
        $this->get(route('tasks.assigned.creator',['creator'=>$creator,'month'=>11,'year'=>2026]))->assertOk()->assertSee('Tugas milik Kadiv')->assertDontSee('<html',false);
        $this->actingAs($creator)->get(route('tasks.assigned.creator',$creator))->assertForbidden();
        $this->get(route('tasks.assigned',['people_search'=>'directory-fo','people_role'=>'fo']))->assertOk()->assertSee('directory-fo')->assertDontSee('directory-empty');
    }

    public function test_batched_weight_summaries_match_existing_budgets_and_effective_role_filters(): void
    {
        $this->withoutVite();
        $finance=Division::create(['code'=>'finance','name'=>'Finance']);$hr=Division::create(['code'=>'hr','name'=>'HR']);
        $kadiv=$this->user('summary-kadiv',['kadiv']);$kadiv->update(['division_id'=>$finance->id]);$admin=$this->user('summary-admin',['superadmin']);
        $fo=$this->user('summary-fo',['fo']);$korwil=$this->user('summary-korwil',['manager','korwil']);$am=$this->user('summary-am',['manager']);
        $own=$this->entry($fo,'self','numeric',$finance)->taskAssignee;$own->update(['weight_percent'=>15]);
        $this->entry($fo,'self','numeric',$hr)->taskAssignee->update(['weight_percent'=>5]);
        $frozen=$this->entry($fo,'self','numeric',$finance)->taskAssignee;$frozen->update(['finalized_at'=>now(),'final_percentage'=>10]);
        $service=app(\App\Services\PersonalTaskWeightService::class);
        foreach ([$kadiv,$admin] as $actor) {
            foreach ([false,true] as $composed) {
                if ($composed) {
                    KpiComposition::updateOrCreate(['subject_key'=>'role:fo','period_month'=>'2026-11-01','division'=>'finance'],['task_percent'=>15]);
                    KpiComposition::updateOrCreate(['subject_key'=>'role:fo','period_month'=>'2026-11-01','division'=>'hr'],['task_percent'=>5]);
                }
                $assignments=$service->assignments($fo,$actor,Carbon::parse('2026-11-01'));
                $budgets=$service->budgets($fo,$actor,Carbon::parse('2026-11-01'),$assignments);
                $expected=array_sum(array_column($budgets,'expected'));
                $summary=$service->summaries(collect([$fo]),$actor,Carbon::parse('2026-11-01'))[$fo->id];
                $this->assertEquals($expected,$summary->expected);$this->assertEquals($assignments->sum('weight_percent'),$summary->total);
                $this->assertSame($assignments->count(),$summary->jumlah);
                KpiComposition::query()->delete();
            }
        }
        $response=$this->actingAs($kadiv)->get(route('tasks.assigned',['people_role'=>'manager']))->assertOk();
        $this->assertSame([$am->id],$response->viewData('team')->pluck('id')->all());
        $response=$this->get(route('tasks.assigned',['people_role'=>'korwil']))->assertOk();
        $this->assertSame([$korwil->id],$response->viewData('team')->pluck('id')->all());
    }

    public function test_proportional_personal_target_cannot_be_cleared_or_rounded_to_zero(): void
    {
        $finance=Division::create(['code'=>'finance','name'=>'Finance']);
        $kadiv=$this->user('target-positive-kadiv',['kadiv']);$kadiv->update(['division_id'=>$finance->id]);$fo=$this->user('target-positive-fo',['fo']);
        $entry=$this->entry($fo,'self','numeric',$finance);$entry->taskAssignee->task->update(['numeric_scoring'=>'proportional']);
        KpiComposition::create(['subject_key'=>'role:fo','period_month'=>'2026-11-01','division'=>'finance','task_percent'=>10]);
        $assignment=$entry->taskAssignee;
        foreach ([null,0,0.001] as $target) {
            $this->actingAs($kadiv)->put(route('tasks.weight-reinput.update',$fo),['month'=>'2026-11','weights'=>[$assignment->id=>10],'targets'=>[$assignment->id=>$target]])->assertSessionHasErrors('targets');
            $this->assertEquals(100,$assignment->fresh()->individual_target);
        }
    }

    public function test_reconciliation_search_and_export_preserve_final_scores_and_visibility(): void
    {
        $this->withoutVite();
        $fo=$this->user('final-search-owner',['fo']);$other=$this->user('final-search-hidden',['fo']);
        $row=fn($user)=>['user'=>$user,'branch'=>'A','am'=>'-','korwil'=>'-','fo_count'=>0,'divisions'=>[],'items'=>[],'excluded'=>0,'coverage'=>null,'total'=>['percent'=>80.0,'label'=>'80%','tone'=>'green','scored'=>true]];
        $report=['role'=>'fo','month'=>Carbon::parse('2026-10-01'),'specs'=>[],'divisionKeys'=>[],'rows'=>[$row($fo),$row($other)],'stats'=>['users'=>2,'scored'=>2,'average'=>80,'attention'=>0],'finalized_at'=>now()];
        $snapshots=\Mockery::mock(\App\Services\KpiSnapshotService2::class);$snapshots->shouldReceive('load')->andReturn($report);$this->instance(\App\Services\KpiSnapshotService2::class,$snapshots);
        $visibility=\Mockery::mock(\App\Services\KpiVisibilityService::class);$visibility->shouldReceive('visibleUserIds')->andReturn([$fo->id]);$this->instance(\App\Services\KpiVisibilityService::class,$visibility);
        $presenter=\Mockery::mock(\App\Services\KpiReportPresenter::class);$presenter->shouldNotReceive('build');$this->instance(\App\Services\KpiReportPresenter::class,$presenter);
        $ctx=['role'=>'fo','month'=>'2026-10'];
        $this->actingAs($fo)->get(route('kpi-reconciliation.index',$ctx+['search'=>'']))->assertOk()->assertViewHas('report',fn($r)=>count($r['rows'])===1 && $r['mode']==='final');
        $this->get(route('kpi-reconciliation.index',$ctx+['search'=>$other->username]))->assertOk()->assertViewHas('report',fn($r)=>$r['rows']===[]);
        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->get(route('kpi-reconciliation.export',$ctx+['search'=>$fo->username]))->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('rekonsiliasi_kpi_fo_2026-10.xlsx',fn($export)=>count($export->array())===1 && $export->array()[0][0]===$fo->username && in_array(80.0,$export->array()[0],true));
    }

    public function test_reconciliation_kadiv_scope_is_self_for_kadiv_role_and_division_only_for_staff(): void
    {
        $business = Division::create(['name' => 'Bisnis scope', 'code' => 'business-scope']);
        $finance = Division::create(['name' => 'Finance scope', 'code' => 'finance-scope']);
        $kadiv = $this->user('business-kadiv-scope', ['kadiv', 'marketing']);
        $kadiv->update(['division_id' => $business->id]);
        $otherKadiv = $this->user('finance-kadiv-scope', ['kadiv']);
        $otherKadiv->update(['division_id' => $finance->id]);
        $businessStaff = $this->user('business-staff-scope', ['staff']);
        $businessStaff->update(['division_id' => $business->id]);
        $financeStaff = $this->user('finance-staff-scope', ['staff']);
        $financeStaff->update(['division_id' => $finance->id]);

        $users = [$kadiv, $otherKadiv, $businessStaff, $financeStaff];
        $rows = array_map(fn ($user) => [
            'user' => $user, 'branch' => '-', 'am' => '-', 'korwil' => '-', 'fo_count' => 0,
            'divisions' => [], 'items' => [], 'excluded' => 0, 'coverage' => null,
            'total' => ['percent' => 80.0, 'label' => '80%', 'tone' => 'green', 'scored' => true],
        ], $users);
        $snapshots = \Mockery::mock(\App\Services\KpiSnapshotService2::class);
        $snapshots->shouldReceive('load')->andReturnUsing(fn () => [
            'rows' => $rows, 'specs' => [], 'divisionKeys' => [], 'mode' => 'final', 'finalized_at' => now(),
        ]);
        $this->instance(\App\Services\KpiSnapshotService2::class, $snapshots);

        $this->withoutVite()->actingAs($kadiv)
            ->get(route('kpi-reconciliation.index', ['role' => 'kadiv', 'month' => '2026-10']))
            ->assertOk()->assertViewHas('scoped', true)
            ->assertViewHas('users', fn ($result) => $result->total() === 1 && $result->first()->is($kadiv));
        $this->get(route('kpi-reconciliation.index', ['role' => 'staff', 'month' => '2026-10']))
            ->assertOk()->assertViewHas('users', fn ($result) => $result->total() === 1 && $result->first()->is($businessStaff));
    }

    public function test_documented_month_finalization_and_reopening_cover_all_kpi_roles(): void
    {
        $admin=$this->user('snapshot-guide-admin',['superadmin']);
        $presenter=\Mockery::mock(\App\Services\KpiReportPresenter::class);
        foreach(\App\Services\KpiSnapshotService2::ROLES as $role){
            $person=$this->user('snapshot-guide-'.$role,[$role]);
            $row=['user'=>$person,'branch'=>'A','am'=>'-','korwil'=>'-','fo_count'=>0,'divisions'=>[],'items'=>[],
                'total'=>['percent'=>100,'scored'=>true,'label'=>'100%','tone'=>'green'],'excluded'=>0,'coverage'=>null,
                'composition'=>['task'=>.4,'result'=>.6,'task_weight'=>.4,'result_weight'=>.6,'total'=>1]];
            $presenter->shouldReceive('build')->with($role,\Mockery::any(),null)->once()->andReturn(['rows'=>[$row]]);
        }
        $service=new \App\Services\KpiSnapshotService2($presenter,app(\App\Services\Scoring\KpiSnapshotMapper::class));
        try { $service->finalizeMonth(Carbon::parse('2026-11-01'),$admin->id); $this->fail('Current month must stay open'); }
        catch(\DomainException $e){ $this->assertStringContainsString('masih berjalan',$e->getMessage()); }
        $done=$service->finalizeMonth(Carbon::parse('2026-10-01'),$admin->id);
        $this->assertSame(array_fill_keys(\App\Services\KpiSnapshotService2::ROLES,1),$done);
        $this->assertDatabaseCount('kpi_result_snapshots',5);
        // Normalize Eloquent date casts for SQLite DATE storage, as in the snapshot fixture below.
        DB::table('kpi_result_snapshots')->update(['period_month'=>'2026-10-01']);
        $this->assertNotNull($service->load('staff',Carbon::parse('2026-10-01')));
        $this->assertSame(5,$service->reopenMonth(Carbon::parse('2026-10-01')));
        $this->assertDatabaseCount('kpi_result_snapshots',0);
    }

    public function test_am_decides_fo_without_korwil_and_cannot_reverse_final_rejection(): void
    {
        $fo = $this->user('fo', ['fo']);
        $am = $this->user('am', ['manager']);
        $korwil = $this->user('korwil', ['manager', 'korwil']);
        $entry = $this->entry($fo);
        $entry->update(['value_checklist' => true, 'submitted_at' => now()]);
        $service = app(TaskValidationService::class);
        $this->assertTrue($service->canApprove($am, $entry));
        $this->assertFalse($service->canApprove($korwil, $entry));
        $service->approve($am, $entry, 'rejected', 'Tidak dikerjakan');
        $this->assertSame('rejected', $entry->fresh()->validation_status);
        $this->assertFalse($service->canApprove($am, $entry->fresh()));
        $this->actingAs($fo)->put(route('task-entries.update', $entry), [])->assertForbidden();
    }

    public function test_evaluation_has_no_same_day_limit_and_old_checked_fo_goes_to_am(): void
    {
        $fo = $this->user('fo', ['fo']);
        $am = $this->user('am', ['manager']);
        $e = $this->entry($fo);
        $e->update(['entry_date' => '2026-11-01', 'value_checklist' => true, 'validation_status' => 'checked']);
        app(TaskValidationService::class)->approve($am, $e, 'approved');
        $this->assertSame('approved', $e->fresh()->validation_status);
        $this->assertSame($am->id, $e->fresh()->approved_by);
    }

    public function test_new_acceptance_sets_checklist_achievement_without_rewriting_legacy_decisions(): void
    {
        $fo = $this->user('fo', ['fo']);
        $am = $this->user('am', ['manager']);
        $entry = $this->entry($fo);
        $entry->update(['value_checklist' => false, 'validation_status' => 'approved']);
        $progress = app(\App\Services\TaskProgressService::class);
        $this->assertSame(0.0, $progress->currentPercentage($entry->taskAssignee));
        $entry->update(['validation_status' => 'pending']);
        app(TaskValidationService::class)->approve($am, $entry, 'approved');
        $this->assertTrue($entry->fresh()->value_checklist);
        $this->assertSame(100.0, $progress->currentPercentage($entry->taskAssignee->fresh()));
    }

    public function test_supervisor_input_is_owned_by_fo_and_stores_arbitrary_private_file(): void
    {
        Storage::fake('local');
        $fo = $this->user('fo', ['fo']);
        $am = $this->user('am', ['manager']);
        $e = $this->entry($fo, 'supervisor');
        $this->actingAs($fo)->put(route('task-entries.update', $e), ['result' => 'approved'])->assertForbidden();
        $this->actingAs($am)->put(route('task-entries.update', $e), ['result' => 'approved', 'attachment' => UploadedFile::fake()->create('evidence.custom', 1, 'application/octet-stream')])->assertRedirect();
        $fresh = $e->fresh();
        $this->assertSame($fo->id, $fresh->taskAssignee->user_id);
        $this->assertSame($am->id, $fresh->filled_by);
        $this->assertSame('approved', $fresh->validation_status);
        Storage::disk('local')->assertExists($fresh->attachments->first()->file_path);
        $this->actingAs($fo)->get(route('task-attachments.show', $fresh->attachments->first()))->assertDownload('evidence.custom');
    }

    public function test_composed_scores_from_database_match_document_flow_a(): void
    {
        $fo = $this->user('fo', ['fo']);
        $specs = [];
        $data = [];
        $id = 1;
        foreach ([['finance', 10, 100, [[45, 100], [27, 90], [18, 80]]], ['operasional', 20, 96, [[40, 85], [40, 95]]], ['bisnis', 30, 96, [[35, 90], [35, 80]]], ['hr', 40, 97.5, [[48, 100], [12, 90]]]] as [$key,$ratio,$score,$results]) {
            $div = Division::create(['name' => $key, 'code' => $key]);
            KpiComposition::create(['subject_key' => 'role:fo', 'period_month' => '2026-11-01', 'division' => $key, 'task_percent' => $ratio]);
            $e = $this->entry($fo, 'self', 'numeric', $div);
            $e->taskAssignee->task->update(['repeat_mode' => 'cumulative']);
            $e->taskAssignee->update(['weight_percent' => $ratio]);
            $e->update(['validation_status' => 'approved', 'value_number' => $score]);
            foreach ($results as [$weight,$value]) {
                $specs[] = ['field_id' => $id, 'division' => $key, 'formula' => 'ratio', 'weight' => $weight];
                $data[$id++] = ['value' => $value, 'target' => 100];
            }
        }
        $result = app(KpiCalculator::class)->scoreUser($specs, $data, []);
        $composed = app(KpiCompositionService::class)->forUser($fo, 'fo', Carbon::parse('2026-11-01'), $result);
        $this->assertEqualsWithDelta(.9275, $composed['total'], 1e-12, json_encode($composed));
        $this->assertEqualsWithDelta($composed['flow_a'], $composed['total'], 1e-12);
        TaskEntry::first()->update(['validation_status' => 'pending']);
        $this->assertNull(app(KpiCompositionService::class)->forUser($fo, 'fo', Carbon::parse('2026-11-01'), $result)['total']);
        TaskEntry::first()->update(['validation_status' => 'approved']);
        TaskAssignee::first()->update(['weight_percent' => 9.99]);
        $this->assertNull(app(KpiCompositionService::class)->forUser($fo, 'fo', Carbon::parse('2026-11-01'), $result)['total']);
    }

    public function test_kadiv_bulk_creation_sets_default_weight_and_role_filters_render(): void
    {
        $kadiv = $this->user('kadiv', ['kadiv']);
        $div = Division::create(['code' => 'finance', 'name' => 'Finance']);
        $kadiv->update(['division_id' => $div->id]);
        $fo = $this->user('fo', ['fo']);
        $am = $this->user('am', ['manager']);
        $korwil = $this->user('korwil', ['manager', 'korwil']);
        $this->actingAs($kadiv)->get(route('tasks.create'))->assertOk()->assertSee('Bobot asli tugas')->assertSee('roleFilter');
        $this->post(route('tasks.store'), ['title' => 'Bulk', 'tracking_mode' => 'checklist', 'unit_type' => 'number', 'repeat_mode' => 'once', 'kpi_month' => '2026-11', 'task_date' => '2026-11-20', 'division_scope' => $div->id, 'input_by' => 'self', 'attachment_policy' => 'required', 'default_weight' => 10, 'assignee_ids' => [$fo->id, $am->id, $korwil->id]])->assertRedirect();
        $this->assertSame(3, TaskAssignee::count());
        $this->assertSame(['10.00'], TaskAssignee::all()->pluck('weight_percent')->unique()->values()->all());
        $this->get(route('kpi-compositions.index'))->assertOk();
    }

    public function test_creation_once_uses_only_chosen_day_and_allows_later_decision(): void
    {
        $admin=$this->user('date-admin',['superadmin']);
        $fo=$this->user('date-fo',['fo']);
        $am=$this->user('date-am',['manager']);
        $div=Division::create(['name'=>'OPR','code'=>'opr']);
        $payload=['title'=>'Chosen day','tracking_mode'=>'checklist','unit_type'=>'number','repeat_mode'=>'once',
            'kpi_month'=>'2026-11','task_date'=>'2026-11-20','period_start'=>'2026-11-01','period_end'=>'2027-01-31',
            'division_scope'=>$div->id,'input_by'=>'self','attachment_policy'=>'none','default_weight'=>10,'assignee_ids'=>[$fo->id]];
        $this->actingAs($admin)->post(route('tasks.store'),$payload)->assertSessionHasNoErrors()->assertRedirect();
        $task=Task::first();
        $this->assertSame('2026-11-20',$task->period_start->toDateString());
        $this->assertSame('2026-11-20',$task->period_end->toDateString());
        $entry=$task->assignees->first()->entries->first();
        $policy=app(\App\Services\TaskEntryPolicy::class);
        $this->assertFalse($policy->canFill($fo,$entry));
        Carbon::setTestNow('2026-11-20 12:00');
        $this->assertTrue($policy->canFill($fo,$entry));
        $entry->update(['value_checklist'=>true,'submitted_at'=>now()]);
        Carbon::setTestNow('2026-11-21 12:00');
        $this->assertFalse($policy->canFill($fo,$entry->fresh()));
        app(TaskValidationService::class)->approve($am,$entry->fresh(),'approved');
        $this->assertSame('approved',$entry->fresh()->validation_status);
    }

    public function test_creation_enforces_real_dates_and_selected_month_for_once_and_ranges(): void
    {
        $admin=$this->user('month-admin',['superadmin']);
        $fo=$this->user('month-fo',['fo']);
        $div=Division::create(['name'=>'OPR','code'=>'opr']);
        $base=['title'=>'Month boundary','tracking_mode'=>'numeric','unit_type'=>'number','division_scope'=>$div->id,
            'input_by'=>'self','attachment_policy'=>'none','default_weight'=>10,'assignee_ids'=>[$fo->id]];
        $this->actingAs($admin);
        foreach(['2027-02'=>28,'2028-02'=>29,'2026-11'=>30,'2026-12'=>31,'2027-01'=>31] as $month=>$last){
            foreach(['once','cumulative'] as $mode){
                $dates=['repeat_mode'=>$mode,'kpi_month'=>$month,'task_date'=>"$month-$last",'period_start'=>"$month-01",'period_end'=>"$month-$last"];
                $this->post(route('tasks.store'),$base+$dates)->assertSessionHasNoErrors()->assertRedirect();
                $task=Task::latest('id')->first();
                $this->assertSame("$month-$last",$task->period_end->toDateString());
                $this->assertSame($mode==='once'?"$month-$last":"$month-01",$task->period_start->toDateString());
            }
        }
        $count=Task::count();
        foreach([
            ['repeat_mode'=>'once','kpi_month'=>'2027-02','task_date'=>'2027-02-29'],
            ['repeat_mode'=>'once','kpi_month'=>'2026-11','task_date'=>'2026-12-01'],
            ['repeat_mode'=>'once','kpi_month'=>'2026-11'],
            ['repeat_mode'=>'cumulative','kpi_month'=>'2026-11','period_start'=>'2026-11-15','period_end'=>'2026-12-01'],
            ['repeat_mode'=>'daily_split','kpi_month'=>'2026-11','period_start'=>'2026-10-31','period_end'=>'2026-11-30'],
            ['repeat_mode'=>'cumulative','kpi_month'=>'2026-11','period_start'=>'2026-11-20','period_end'=>'2026-11-19'],
        ] as $bad) $this->post(route('tasks.store'),$base+$bad)->assertSessionHasErrors();
        $this->assertSame($count,Task::count());
    }

    public function test_task_board_scopes_owner_live_history_and_month_navigation(): void
    {
        $this->withoutVite();
        $fo=$this->user('board-fo',['fo']);
        $other=$this->user('other-fo',['fo']);
        $mine=$this->entry($fo); $mine->taskAssignee->task->update(['title'=>'Waiting report']);
        $mine->update(['value_checklist'=>false,'submitted_at'=>now()]);
        $future=$this->entry($fo);$future->taskAssignee->task->update(['title'=>'Future work','period_start'=>'2026-11-20','period_end'=>'2026-11-20']);
        $private=$this->entry($other);$private->taskAssignee->task->update(['title'=>'Other private work']);
        $supervisor=$this->entry($fo,'supervisor');$supervisor->taskAssignee->task->update(['title'=>'Supervisor work']);
        $response=$this->actingAs($fo)->get(route('tasks.my-tasks'));
        $response->assertOk()->assertSee('Akan Datang')->assertSee('Lihat Riwayat Tugas')->assertSee('Menunggu pengisian atasan')->assertDontSee('Other private work');
        $response->assertDontSee('data-board-section="history"',false)->assertSee('Waiting report')->assertViewHas('todayEntries',fn($rows)=>$rows->total()===1);
        $this->get(route('tasks.my-kpi',['tab'=>'history']))->assertOk()->assertSee('Menunggu keputusan')->assertSee('Belum masuk ke progres tugas; menunggu keputusan atasan.')
            ->assertDontSee('Other private work')->assertViewHas('history',fn($rows)=>$rows->total()===1);
        $response->assertViewHas('activeAssignees',fn($rows)=>$rows->count()===1);
        $response->assertViewHas('upcomingAssignees',fn($rows)=>$rows->count()===1);
        $this->get(route('tasks.my-tasks',['month'=>10,'year'=>2026]))->assertOk()
            ->assertViewHas('upcomingAssignees',fn($rows)=>$rows->count()===1)
            ->assertViewHas('activeAssignees',fn($rows)=>$rows->count()===1);
        $this->get(route('tasks.my-kpi',['tab'=>'history','month'=>10,'year'=>2026]))->assertOk()->assertViewHas('history',fn($rows)=>$rows->total()===0);
    }

    public function test_creation_daily_range_uses_calendar_and_final_month_stays_locked(): void
    {
        (require database_path('migrations/2026_09_22_103627_create_period_working_days_table.php'))->up();
        $admin=$this->user('daily-create-admin',['superadmin']);
        $fo=$this->user('daily-create-fo',['fo']);
        $div=Division::create(['name'=>'OPR','code'=>'opr']);
        DB::table('period_working_days')->insert([['tanggal'=>'2026-11-16','set_by'=>$admin->id],['tanggal'=>'2026-11-18','set_by'=>$admin->id],['tanggal'=>'2026-11-30','set_by'=>$admin->id]]);
        $payload=['title'=>'Daily range','tracking_mode'=>'checklist','unit_type'=>'number','repeat_mode'=>'daily_split',
            'kpi_month'=>'2026-11','period_start'=>'2026-11-16','period_end'=>'2026-11-18',
            'division_scope'=>$div->id,'input_by'=>'self','attachment_policy'=>'none','default_weight'=>10,'assignee_ids'=>[$fo->id]];
        $this->actingAs($admin)->post(route('tasks.store'),$payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['2026-11-16','2026-11-18'],TaskEntry::all()->map(fn($e)=>$e->entry_date->toDateString())->all());
        $this->withoutVite();
        $this->actingAs($fo)->get(route('tasks.my-tasks'))->assertOk()
            ->assertViewHas('upcomingAssignees',fn($rows)=>$rows->count()===1 && $rows->first()['schedule']==='2026-11-16');
        Carbon::setTestNow('2026-11-16 10:00');
        $this->get(route('tasks.my-tasks'))->assertOk()->assertViewHas('activeAssignees',fn($rows)=>$rows->count()===1);
        $entry=TaskEntry::first();$entry->update(['value_checklist'=>false,'submitted_at'=>now()]);
        // SQLite's DATE cast writes a timestamp; normalize to native DATE values for the existing score query.
        foreach(TaskEntry::all() as $e)DB::table('task_entries')->where('id',$e->id)->update(['entry_date'=>$e->entry_date->toDateString()]);
        $this->get(route('tasks.my-tasks'))->assertOk()->assertViewHas('activeAssignees',fn($rows)=>$rows->isEmpty());
        $this->get(route('tasks.my-kpi',['tab'=>'history']))->assertOk()->assertViewHas('history',fn($rows)=>$rows->first()['counts']['Menunggu keputusan']===1);
        Carbon::setTestNow('2026-11-17 10:00');
        $am=$this->user('daily-board-am',['manager']);
        app(TaskValidationService::class)->approve($am,$entry->fresh(),'approved');
        $this->get(route('tasks.my-kpi',['tab'=>'history']))->assertOk()->assertSee('Laporan diterima dan masuk ke progres tugas')
            ->assertViewHas('history',fn($rows)=>$rows->first()['percentage']===100.0);
        Carbon::setTestNow('2026-11-19 10:00');
        $this->get(route('tasks.my-kpi',['tab'=>'history']))->assertOk()->assertViewHas('history',fn($rows)=>$rows->first()['percentage']===50.0 && $rows->first()['counts']['Terlewat']===1);
        $this->actingAs($admin);
        DB::table('kpi_result_snapshots')->insert(['period_month'=>'2026-11-01','role'=>'fo','user_id'=>$fo->id,'user_name'=>$fo->name,'username'=>$fo->username,'payload'=>'{}','finalized_at'=>now()]);
        $this->post(route('tasks.store'),$payload)->assertSessionHasErrors('month');
        $this->assertDatabaseCount('tasks',1);
    }

    public function test_invalid_creation_preserves_month_and_dates_for_correction(): void
    {
        $this->withoutVite();
        $admin=$this->user('old-date-admin',['superadmin']);
        $this->actingAs($admin)->from(route('tasks.create'))->post(route('tasks.store'),[
            'kpi_month'=>'2028-02','repeat_mode'=>'cumulative','period_start'=>'2028-02-20','period_end'=>'2028-03-01',
        ])->assertRedirect(route('tasks.create'))->assertSessionHasErrors('period_end')
            ->assertSessionHas('_old_input.kpi_month','2028-02')
            ->assertSessionHas('_old_input.period_start','2028-02-20');
        $this->get(route('tasks.create'))->assertOk()->assertSee('value="2028-02"',false)->assertSee('2028-02-20');
    }

    public function test_task_history_keeps_eight_cards_and_existing_pagination_query(): void
    {
        $this->withoutVite();
        $fo=$this->user('pagination-fo',['fo']);
        for($i=1;$i<=9;$i++){
            $entry=$this->entry($fo);
            $entry->taskAssignee->task->update(['title'=>'Report '.$i]);
            $entry->update(['value_checklist'=>true,'submitted_at'=>now()]);
        }
        $this->actingAs($fo)->get(route('tasks.my-kpi',['tab'=>'history','month'=>11,'year'=>2026]))->assertOk()
            ->assertViewHas('history',fn($rows)=>$rows->total()===9 && $rows->count()===8 && $rows->getPageName()==='history_page');
        $this->get(route('tasks.my-kpi',['tab'=>'history','month'=>11,'year'=>2026,'history_page'=>2]))->assertOk()
            ->assertViewHas('history',fn($rows)=>$rows->count()===1 && $rows->currentPage()===2 && str_contains($rows->previousPageUrl(),'month=11'));
    }

    public function test_additional_tab_is_month_scoped_in_personal_and_supervisor_kpi_views(): void
    {
        $this->withoutVite();
        $fo = $this->user('additional-tab-fo', ['fo']);
        $am = $this->user('additional-tab-am', ['manager']);
        $korwil = $this->user('additional-tab-korwil', ['manager', 'korwil']);

        for ($i = 1; $i <= 6; $i++) {
            $task = Task::create([
                'title' => 'Additional November '.$i,
                'tracking_mode' => 'checklist',
                'unit_type' => 'number',
                'has_weight' => false,
                'repeat_mode' => 'once',
                'status' => 'active',
                'created_by' => $fo->id,
            ]);
            $assignee = TaskAssignee::create(['task_id' => $task->id, 'user_id' => $fo->id]);
            TaskEntry::create(['task_assignee_id' => $assignee->id, 'value_checklist' => true, 'validation_status' => null]);
        }
        $oldTask = Task::create([
            'title' => 'Additional October', 'tracking_mode' => 'numeric', 'unit_type' => 'number', 'has_weight' => false,
            'repeat_mode' => 'once', 'status' => 'active', 'created_by' => $fo->id,
        ]);
        $oldAssignee = TaskAssignee::create(['task_id' => $oldTask->id, 'user_id' => $fo->id]);
        DB::table('task_assignees')->where('id', $oldAssignee->id)->update(['created_at' => '2026-10-31 12:00:00']);
        $weightedEntry = $this->entry($fo);
        $weightedEntry->update(['value_checklist' => true, 'submitted_at' => now()]);

        $this->actingAs($fo)->get(route('tasks.my-kpi', ['tab' => 'additional', 'month' => 11, 'year' => 2026]))
            ->assertOk()->assertSee('Additional November')->assertDontSee('Additional October')
            ->assertSee('Kelola Tugas Tambahan di Tugas Saya')->assertSee('additional_page=2', false)
            ->assertViewHas('additionalTasks', fn ($rows) => $rows->total() === 6 && $rows->count() === 5);

        $this->actingAs($am)->get(route('tasks.team-member-detail', ['user' => $fo->id, 'tab' => 'additional', 'month' => 11, 'year' => 2026]))
            ->assertOk()->assertSee('Additional November')->assertDontSee('Additional October')
            ->assertSee('Hanya lihat')->assertDontSee('Kelola Tugas Tambahan di Tugas Saya')
            ->assertViewHas('additionalTasks', fn ($rows) => $rows->total() === 6 && $rows->count() === 5);

        $this->actingAs($am)->get(route('tasks.team-member-detail', ['user' => $fo->id, 'tab' => 'history', 'month' => 11, 'year' => 2026]))
            ->assertOk()->assertSee('Menunggu keputusan')->assertDontSee('Ubah Isian')
            ->assertViewHas('history', fn ($rows) => $rows->total() === 1 && $rows->first()['rows']->first()['entry']->id === $weightedEntry->id);

        $this->actingAs($am)->get(route('tasks.team-drilldown'))
            ->assertOk()->assertSee('KPI Tugas Tim');
        $this->actingAs($korwil)->get(route('tasks.team-drilldown'))
            ->assertOk()->assertSee('KPI Tugas Tim')->assertSee($fo->name);
    }

    public function test_personal_history_filters_scope_and_safe_return_context(): void
    {
        $this->withoutVite();
        $fo=$this->user('personal-history',['fo']); $other=$this->user('personal-private',['fo']);
        $entry=$this->entry($fo,'self','numeric');
        $foreign=$this->entry($other);
        $this->actingAs($fo)->put(route('task-entries.update',$entry),['value_number'=>80,'return_context'=>'tasks'])
            ->assertRedirect(route('tasks.my-tasks'))->assertSessionHas('entry_history_url');
        $url=route('tasks.my-kpi',['tab'=>'history','month'=>11,'year'=>2026,'assignee'=>$entry->task_assignee_id]);
        $this->get($url)->assertOk()->assertSee('Ubah Isian')->assertSee('value="history"',false)
            ->assertViewHas('history',fn($rows)=>$rows->count()===1);
        $this->get(route('tasks.my-kpi',['tab'=>'history','status'=>'approved']))->assertOk()->assertViewHas('history',fn($rows)=>$rows->isEmpty());
        $this->get(route('tasks.my-kpi',['tab'=>'history','status'=>'pending','search'=>'Test task']))->assertOk()->assertViewHas('history',fn($rows)=>$rows->total()===1);
        $this->get(route('tasks.my-kpi',['tab'=>'history','search'=>'no match']))->assertOk()->assertViewHas('history',fn($rows)=>$rows->isEmpty());
        $this->get(route('tasks.my-kpi',['tab'=>'history','assignee'=>$foreign->task_assignee_id]))->assertNotFound();
        $this->put(route('task-entries.update',$entry),['value_number'=>90,'return_context'=>'history'])
            ->assertRedirect($url.'#assignment-'.$entry->task_assignee_id);
        $this->put(route('task-entries.update',$entry),['value_number'=>95,'return_context'=>'https://example.test'])
            ->assertSessionHasErrors('return_context');
        $this->assertSame(90.0,(float)$entry->fresh()->value_number);
        Carbon::setTestNow('2026-11-14 10:00');
        $this->get($url)->assertOk()->assertDontSee('Ubah Isian');
    }

    public function test_team_kpi_batches_monthly_calculation_and_searches_within_selected_group(): void
    {
        $am = $this->user('batch-team-am', ['manager']);
        $foA = $this->user('batch-team-fo-a', ['fo']);
        $foB = $this->user('batch-team-fo-b', ['fo']);
        foreach ([$foA, $foB] as $fo) {
            $entry = $this->entry($fo);
            $entry->update(['value_checklist' => true, 'validation_status' => 'approved']);
        }
        $sample = TaskAssignee::with(['task', 'entries'])->where('user_id', $foA->id)->firstOrFail();
        $this->assertSame(100.0, app(\App\Services\TaskProgressService::class)->currentPercentage($sample));

        $queryCount = 0;
        DB::listen(function () use (&$queryCount) { $queryCount++; });
        $response = $this->actingAs($am)->get(route('tasks.team-drilldown', ['month' => 11, 'year' => 2026]));
        $response->assertOk()->assertSee('KPI Tugas')->assertDontSee('Bobot perlu dicek')->assertViewHas('group', 'lapangan')
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 2);
        $rows = $response->viewData('rows');
        $this->assertTrue($rows->every(fn ($row) => abs($row['percentage'] - 10.0) < 0.001), json_encode($rows->map(fn ($row) => [$row['user']->id, $row['percentage']])->all()));
        $this->assertLessThan(45, $queryCount, 'Team monthly KPI data should be loaded in batches, not once per task and person.');

        $this->get(route('tasks.team-drilldown', ['month' => 11, 'year' => 2026, 'group' => 'lapangan', 'role' => 'fo', 'search' => $foA->username]))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->count() === 1 && $rows->first()['user']->is($foA));
        $this->get(route('tasks.team-drilldown', ['group' => 'head_office']))->assertNotFound();
    }

    public function test_team_kpi_head_office_and_field_tabs_obey_viewer_visibility(): void
    {
        $division = Division::create(['name' => 'Team scope', 'code' => 'team-scope']);
        $director = $this->user('team-tab-director', ['direktur_utama']);
        $kadiv = $this->user('team-tab-kadiv', ['kadiv']);
        $kadiv->update(['division_id' => $division->id]);
        $staff = $this->user('team-tab-staff', ['staff']);
        $staff->update(['division_id' => $division->id]);
        $korwil = $this->user('team-tab-korwil', ['manager', 'korwil']);
        $am = $this->user('team-tab-am', ['manager']);
        $fo = $this->user('team-tab-fo', ['fo']);

        $this->actingAs($director)->get(route('tasks.team-drilldown', ['group' => 'head_office']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('user.id')->contains($kadiv->id)
                && $rows->pluck('user.id')->contains($staff->id));
        $this->get(route('tasks.team-drilldown', ['group' => 'lapangan']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => collect([$korwil->id, $am->id, $fo->id])->every(fn ($id) => $rows->pluck('user.id')->contains($id)));

        $this->actingAs($kadiv)->get(route('tasks.team-drilldown', ['group' => 'head_office']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->count() === 1 && $rows->first()['user']->is($staff));
        $this->get(route('tasks.team-drilldown', ['group' => 'lapangan']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('user.id')->contains($fo->id));

        $this->actingAs($staff)->get(route('tasks.team-drilldown'))
            ->assertOk()->assertViewHas('groupOptions', fn ($options) => array_keys($options) === ['lapangan'])
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('user.id')->contains($fo->id));
        $this->get(route('tasks.team-drilldown', ['group' => 'head_office']))->assertNotFound();
    }

    public function test_staff_task_export_is_scoped_to_kadiv_division_and_directors_can_export_kadiv_tasks(): void
    {
        $this->withoutVite();
        $divisionA = Division::create(['name' => 'Export division A', 'code' => 'export-a']);
        $divisionB = Division::create(['name' => 'Export division B', 'code' => 'export-b']);
        $kadiv = $this->user('export-kadiv', ['kadiv']);
        $kadiv->update(['division_id' => $divisionA->id]);
        $staffA = $this->user('export-staff-a', ['staff']);
        $staffA->update(['division_id' => $divisionA->id]);
        $staffB = $this->user('export-staff-b', ['staff']);
        $staffB->update(['division_id' => $divisionB->id]);
        $director = $this->user('export-director', ['direktur_utama']);
        $am = $this->user('export-am', ['manager']);
        $fieldFo = $this->user('export-field-fo', ['fo']);
        $this->entry($staffA, 'self', 'numeric', $divisionA);
        $this->entry($staffB, 'self', 'numeric', $divisionB);
        $this->entry($kadiv, 'self', 'numeric', $divisionA);
        $this->entry($fieldFo, 'self', 'numeric', $divisionB);

        $this->actingAs($kadiv)->get(route('tasks.team-drilldown', ['group' => 'head_office']))
            ->assertOk()->assertSee('data-staff-division-id="'.$divisionA->id.'"', false)
            ->assertSee('data-division-id="'.$divisionB->id.'"', false)->assertSee('hidden disabled', false);

        $response = $this->actingAs($kadiv)->get(route('tasks.team-drilldown.export', [
            'month' => '2026-11', 'role' => 'staff', 'format' => 'summary',
        ]))->assertOk()->assertDownload('kpi-tugas_staff_2026-11_ringkasan.csv');
        ob_start();
        $response->baseResponse->sendContent();
        $kadivCsv = ob_get_clean();
        $this->assertStringContainsString($staffA->name, $kadivCsv);
        $this->assertStringNotContainsString($staffB->name, $kadivCsv);

        $directorKadivResponse = $this->actingAs($director)->get(route('tasks.team-drilldown.export', [
            'month' => '2026-11', 'role' => 'kadiv', 'format' => 'summary',
        ]))->assertOk()->assertDownload('kpi-tugas_kadiv_2026-11_ringkasan.csv');
        ob_start();
        $directorKadivResponse->baseResponse->sendContent();
        $kadivCsv = ob_get_clean();
        $this->assertStringContainsString($kadiv->name, $kadivCsv);

        $directorStaffResponse = $this->get(route('tasks.team-drilldown.export', [
            'month' => '2026-11', 'role' => 'staff', 'format' => 'summary',
        ]))->assertOk();
        ob_start();
        $directorStaffResponse->baseResponse->sendContent();
        $directorStaffCsv = ob_get_clean();
        $this->assertStringContainsString($staffA->name, $directorStaffCsv);
        $this->assertStringContainsString($staffB->name, $directorStaffCsv);
        $this->actingAs($kadiv)->get(route('tasks.team-drilldown.export', [
            'month' => '2026-11', 'role' => 'kadiv', 'format' => 'summary',
        ]))->assertForbidden();
        $this->actingAs($am)->get(route('tasks.team-drilldown.export', [
            'month' => '2026-11', 'role' => 'staff', 'format' => 'summary',
        ]))->assertForbidden();
    }

    public function test_personal_history_division_filter_combines_with_other_filters_and_pagination(): void
    {
        $this->withoutVite();
        $fo = $this->user('division-history-fo', ['fo']);
        $finance = Division::create(['name' => 'Finance history', 'code' => 'finance-history']);
        $hr = Division::create(['name' => 'HR history', 'code' => 'hr-history']);
        for ($i = 1; $i <= 9; $i++) {
            $entry = $this->entry($fo, 'self', 'checklist', $finance);
            $entry->taskAssignee->task->update(['title' => 'Finance history '.$i]);
            $entry->update(['value_checklist' => false, 'submitted_at' => now()]);
        }
        $other = $this->entry($fo, 'self', 'checklist', $hr);
        $other->taskAssignee->task->update(['title' => 'HR history only']);
        $other->update(['value_checklist' => false, 'submitted_at' => now()]);

        $filters = ['tab' => 'history', 'month' => 11, 'year' => 2026, 'division_id' => $finance->id, 'status' => 'pending', 'search' => 'Finance history'];
        $this->actingAs($fo)->get(route('tasks.my-kpi', $filters))->assertOk()
            ->assertSee('Finance history 1')->assertDontSee('HR history only')->assertSee('value="'.$finance->id.'" selected', false)
            ->assertSee('Progres tugas')->assertSee('history_page=2', false)->assertSee('division_id='.$finance->id, false)
            ->assertViewHas('history', fn ($rows) => $rows->total() === 9 && $rows->count() === 8);
        $this->get(route('tasks.my-kpi', $filters + ['history_page' => 2]))->assertOk()
            ->assertViewHas('history', fn ($rows) => $rows->count() === 1 && $rows->currentPage() === 2);
    }

    public function test_personal_summary_uses_composition_without_legacy_recalculation(): void
    {
        $this->withoutVite();
        $fo=$this->user('summary-live',['fo']);
        KpiComposition::create(['subject_key'=>'role:fo','period_month'=>'2026-11-01','division'=>'finance','task_percent'=>40]);
        $data=require base_path('docs/modul-pengguna/personal-summary-fixture.php');
        $data['composition']['task_details']=$data['taskDetails'];
        $this->mock(\App\Services\KpiResultService::class)->shouldReceive('forRole')->once()->andReturn(['rows'=>[$fo->id=>['composition'=>$data['composition']]]]);
        $this->mock(\App\Services\KpiSnapshotService::class)->shouldNotReceive('getOrCalculateMonthly');
        $this->actingAs($fo)->get(route('tasks.my-kpi'))->assertOk()->assertSee('86.000%')->assertSee('80.000%')->assertSee('90.000%')
            ->assertSee('32.000 poin')->assertSee('54.000 poin')->assertDontSee('Bobot asli')->assertDontSee('Poin dalam divisi')->assertDontSee('Bobot terpasang')
            ->assertDontSee('Isi sekarang')->assertViewHas('taskDetails',$data['taskDetails']);
    }

    public function test_only_fo_and_am_effective_roles_hide_task_weights(): void
    {
        $visibility = app(\App\Services\TaskWeightVisibilityService::class);
        $fo = $this->user('hide-weights-fo', ['fo']);
        $am = $this->user('hide-weights-am', ['manager']);
        $korwil = $this->user('hide-weights-korwil', ['manager', 'korwil']);
        $kadiv = $this->user('hide-weights-kadiv', ['kadiv']);
        $admin = $this->user('hide-weights-admin', ['superadmin']);

        $this->assertFalse($visibility->canView($fo));
        $this->assertFalse($visibility->canView($am));
        $this->assertTrue($visibility->canView($korwil));
        $this->assertTrue($visibility->canView($kadiv));
        $this->assertTrue($visibility->canView($admin));
    }

    public function test_personal_final_snapshot_never_replaced_by_live_details(): void
    {
        $this->withoutVite();
        $fo=$this->user('summary-final',['fo']);
        $composition=['total'=>.725,'task'=>.5,'result'=>.875,'task_weight'=>.4,'result_weight'=>.6];
        $this->mock(\App\Services\KpiSnapshotService2::class)->shouldReceive('load')->andReturn(['rows'=>[['user'=>(object)['id'=>$fo->id],'composition'=>$composition]]]);
        $this->mock(\App\Services\KpiResultService::class)->shouldNotReceive('forRole');
        $this->mock(\App\Services\KpiSnapshotService::class)->shouldNotReceive('getOrCalculateMonthly');
        $this->actingAs($fo)->get(route('tasks.my-kpi'))->assertOk()->assertSee('72.500%')
            ->assertSee('Rincian tugas belum tersimpan pada finalisasi ini')->assertViewHas('isFinal',true);
    }

    public function test_personal_legacy_period_preserves_existing_task_snapshot(): void
    {
        $this->withoutVite();
        $fo=$this->user('legacy-summary',['fo']);$entry=$this->entry($fo);
        $this->mock(\App\Services\KpiSnapshotService::class, function ($mock) {
            $mock->shouldReceive('getOrCalculateMonthly')->once()->andReturn(new \App\Models\UserMonthlyKpi(['total_percentage'=>20]));
            $mock->shouldReceive('getOrCalculateAssignee')->once()->andReturn(80.0);
        });
        $this->mock(\App\Services\KpiResultService::class)->shouldNotReceive('forRole');
        $this->actingAs($fo)->get(route('tasks.my-kpi'))->assertOk()->assertSee('20.000%')->assertSee('80.00%')->assertDontSee('8.00 poin')->assertDontSee('Bobot')->assertSee('periode lama');
    }

    private function resultEditorSchema(): void
    {
        Schema::create('report_categories',function(Blueprint $t){$t->id();$t->string('name');$t->string('code')->unique();$t->text('description')->nullable();$t->integer('order')->default(0);$t->boolean('is_active')->default(true);$t->timestamps();});
        Schema::create('report_fields',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('category_id');$t->unsignedBigInteger('owner_division_id')->nullable();$t->string('name');$t->string('code')->unique();
            $t->string('input_type')->default('number');$t->string('input_source')->default('upload');$t->string('formula')->nullable();$t->string('direction')->default('higher_better');
            $t->string('collect_mode')->default('sum');$t->string('level')->default('user');$t->string('score_division')->nullable();$t->json('validation_rules')->nullable();
            $t->boolean('is_required')->default(false);$t->boolean('is_active')->default(true);$t->integer('order')->default(0);$t->text('help_text')->nullable();$t->string('placeholder')->nullable();$t->timestamps();
        });
        Schema::create('report_template_items',function(Blueprint $t){
            $t->id();$t->string('subject_key');$t->date('period_month');$t->unsignedBigInteger('field_id');$t->boolean('is_kpi')->default(false);$t->decimal('weight',5,2)->nullable();
            foreach(['formula','direction','level','collect_mode','score_division','auto_source'] as $name)$t->string($name)->nullable();
            $t->string('rollup')->default('self');$t->string('limit_mode')->default('absolute');$t->unsignedBigInteger('limit_base_field_id')->nullable();$t->decimal('limit_value',15,2)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();$t->unsignedBigInteger('activated_by')->nullable();$t->timestamp('activated_at')->nullable();$t->timestamps();
        });
        Schema::create('report_targets',function(Blueprint $t){$t->id();$t->date('period_month');$t->unsignedBigInteger('field_id');$t->string('subject_type');$t->unsignedBigInteger('subject_id');$t->decimal('target',15,2)->nullable();$t->decimal('actual',15,2)->nullable();$t->timestamps();});
        foreach (['daily_report_fo_details', 'role_daily_report_entries', 'role_daily_report_attachments'] as $table) {
            Schema::create($table, function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('field_id'); $t->timestamps(); });
        }
        (require database_path('migrations/2026_11_17_000001_add_catalog_archive_and_template_selection_priority.php'))->up();
        // Match MySQL DATE storage; SQLite otherwise retains Eloquent's midnight timestamp.
        DB::statement("CREATE TRIGGER template_date_storage AFTER INSERT ON report_template_items BEGIN UPDATE report_template_items SET period_month=substr(NEW.period_month,1,10) WHERE id=NEW.id; END");
    }

    public function test_director_creates_field_for_selected_kadiv_without_activating_it(): void
    {
        $this->withoutVite();$this->resultEditorSchema();
        $director=$this->user('field-director',['direktur_utama']);$kadiv=$this->user('field-kadiv',['kadiv']);
        $division=Division::create(['code'=>'finance','name'=>'Finance']);$kadiv->update(['division_id'=>$division->id]);
        $payload=['user_id'=>$kadiv->id,'month'=>'2026-11','kind'=>'kadiv','owner_division_id'=>999,'new_indicator'=>['name'=>'Rekap keuangan','input_type'=>'number','input_source'=>'upload']];
        $this->actingAs($director)->post(route('user-templates.fields.store'),$payload)->assertRedirect()->assertSessionHasNoErrors();
        $field=\App\Models\ReportField::firstOrFail();
        $this->assertSame($division->id,(int)$field->owner_division_id);$this->assertSame('kpi_finance',$field->category->code);
        $this->assertSame(0,\App\Models\ReportTemplateItem::count());
        $this->get(route('user-templates.index',['user_id'=>$kadiv->id,'month'=>'2026-11']))->assertOk()->assertSee('Rekap keuangan')->assertSee('Belum digunakan')->assertSee('data-create-indicator',false);
        $this->actingAs($kadiv)->post(route('user-templates.fields.store'),$payload)->assertForbidden();
        $this->actingAs($director)->get(route('master.fields.index'))->assertForbidden();
        $staff=$this->user('field-staff',['staff']);$staff->update(['division_id'=>$division->id]);
        $this->post(route('user-templates.fields.store'),array_replace($payload,['user_id'=>$staff->id]))->assertForbidden();
        $this->post(route('user-templates.fields.store'),array_replace($payload,['month'=>'2026-10']))->assertForbidden();
        $this->assertSame(1,\App\Models\ReportField::count());
    }

    public function test_draft_weight_feedback_and_activation_status_are_explicit(): void
    {
        $this->withoutVite();$this->resultEditorSchema();
        $director=$this->user('draft-director',['direktur_bisnis']);$kadiv=$this->user('draft-kadiv',['kadiv']);
        $division=Division::create(['code'=>'penjualan','name'=>'Penjualan']);$kadiv->update(['division_id'=>$division->id]);
        $category=\App\Models\ReportCategory::create(['code'=>'kpi_penjualan','name'=>'Penjualan']);
        $field=\App\Models\ReportField::create(['category_id'=>$category->id,'owner_division_id'=>$division->id,'name'=>'Penjualan bulanan','code'=>'sales_example','input_type'=>'number','input_source'=>'upload','formula'=>'ratio','is_active'=>true]);
        KpiComposition::create(['subject_key'=>'user:'.$kadiv->id,'period_month'=>'2026-11-01','division'=>'penjualan','task_percent'=>10]);
        $context=['user_id'=>$kadiv->id,'month'=>'2026-11','kind'=>'kadiv'];
        $payload=$context+['items'=>[$field->id=>['use'=>1,'kpi'=>1,'weight'=>80,'formula'=>'ratio']]];
        $this->actingAs($director)->post(route('user-templates.save'),$payload)->assertSessionHasNoErrors()->assertSessionHas('warning',fn($text)=>str_contains($text,'10,00%'));
        $this->get(route('user-templates.index',$context))->assertOk()->assertSee('Draf — belum aktif')->assertSee('data-weight-summary',false);
        $this->get(route('person-targets.index',['kind'=>'kadiv','month'=>'2026-11']))->assertOk()->assertSee('Draf — belum aktif');
        $this->post(route('user-templates.activate'),$context)->assertSessionHas('error');
        $this->assertNull(\App\Models\ReportTemplateItem::first()->activated_at);
        $payload['items'][$field->id]['weight']=90;
        $this->post(route('user-templates.save'),$payload)->assertSessionHasNoErrors();
        $this->post(route('user-templates.activate'),$context)->assertSessionHas('success');
        $this->assertNotNull(\App\Models\ReportTemplateItem::first()->activated_at);
        $this->get(route('person-targets.index',['kind'=>'kadiv','month'=>'2026-11']))->assertOk()->assertSee('Indikator aktif digunakan dalam penilaian.');
    }

    public function test_inline_indicator_respects_division_source_and_final_period(): void
    {
        $this->withoutVite();$this->resultEditorSchema();
        $director=$this->user('field-operations-director',['direktur_operasional']);$kadiv=$this->user('field-no-division',['kadiv']);
        $payload=['user_id'=>$kadiv->id,'month'=>'2026-11','kind'=>'kadiv','new_indicator'=>['name'=>'Bukti operasional','input_type'=>'file','input_source'=>'upload']];
        $this->actingAs($director)->post(route('user-templates.fields.store'),$payload)->assertForbidden();
        $division=Division::create(['code'=>'operasional','name'=>'Operasional']);$kadiv->update(['division_id'=>$division->id]);
        $this->post(route('user-templates.fields.store'),$payload)->assertSessionHasErrors('new_indicator.input_source');
        $this->assertSame(0,\App\Models\ReportField::count());
        $payload['new_indicator']['input_source']='daily';
        $this->post(route('user-templates.fields.store'),$payload)->assertSessionHasNoErrors();
        $this->assertSame(['kind'=>'any'],\App\Models\ReportField::first()->validation_rules);
        DB::table('kpi_result_snapshots')->insert(['period_month'=>'2026-11-01','role'=>'kadiv','user_id'=>$kadiv->id,'user_name'=>$kadiv->name,'username'=>$kadiv->username,'payload'=>'{}','finalized_at'=>now()]);
        $this->post(route('user-templates.fields.store'),$payload)->assertSessionHasErrors('month');
        $this->get(route('user-templates.index',['user_id'=>$kadiv->id,'month'=>'2026-11']))->assertOk()->assertDontSee('data-create-indicator',false);
        $this->assertSame(1,\App\Models\ReportField::count());
    }

    public function test_role_draft_feedback_only_counts_the_selected_division(): void
    {
        $this->withoutVite();$this->resultEditorSchema();
        $kadiv=$this->user('role-weight-kadiv',['kadiv']);
        $finance=Division::create(['code'=>'finance','name'=>'Finance']);$hr=Division::create(['code'=>'hr','name'=>'HR']);$kadiv->update(['division_id'=>$finance->id]);
        $category=\App\Models\ReportCategory::create(['code'=>'keuangan','name'=>'Keuangan']);
        $make=fn($division,$code)=>\App\Models\ReportField::create(['category_id'=>$category->id,'owner_division_id'=>$division->id,'name'=>$code,'code'=>$code,'input_type'=>'number','input_source'=>'upload','formula'=>'ratio','is_active'=>true]);
        $field=$make($finance,'role_finance');$other=$make($hr,'role_hr');
        $hrItem=\App\Models\ReportTemplateItem::create(['subject_key'=>'role:fo','period_month'=>'2026-11-01','field_id'=>$other->id,'is_kpi'=>true,'weight'=>100,'activated_at'=>now()]);
        KpiComposition::create(['subject_key'=>'role:fo','period_month'=>'2026-11-01','division'=>'finance','task_percent'=>40]);
        $context=['role'=>'fo','division'=>'finance','month'=>'2026-11'];
        $payload=$context+['items'=>[$field->id=>['use'=>1,'kpi'=>1,'weight'=>50,'formula'=>'ratio']]];
        $this->actingAs($kadiv)->post(route('report-templates.save'),$payload)->assertSessionHasNoErrors()->assertSessionHas('warning',fn($text)=>str_contains($text,'10,00%'));
        $this->get(route('report-templates.index',$context))->assertOk()->assertSee('Draf — belum aktif');
        $payload['items'][$field->id]['weight']=60;
        $this->post(route('report-templates.save'),$payload)->assertSessionHasNoErrors();
        $this->post(route('report-templates.activate'),$context)->assertSessionHas('success');
        $this->assertSame(100.0,$hrItem->fresh()->weight);
        $this->assertNotNull(\App\Models\ReportTemplateItem::where('field_id',$field->id)->first()->activated_at);
    }

    /** A real template/editor context shared by the catalog regression cases. */
    private function catalogFixture(): array
    {
        $this->withoutVite();
        $this->resultEditorSchema();
        $division = Division::create(['code' => 'finance', 'name' => 'Finance']);
        $kadiv = $this->user('catalog-kadiv', ['kadiv']);
        $kadiv->update(['division_id' => $division->id]);
        $director = $this->user('catalog-director', ['direktur_utama']);
        $category = \App\Models\ReportCategory::create(['code' => 'kpi_finance', 'name' => 'Finance']);
        $fields = collect(['A', 'B', 'C', 'D'])->mapWithKeys(function ($name, $order) use ($division, $category) {
            $field = \App\Models\ReportField::create([
                'name' => 'Indikator '.$name, 'code' => 'catalog_'.$name, 'order' => $order,
                'category_id' => $category->id, 'owner_division_id' => $division->id,
                'input_type' => 'number', 'input_source' => 'upload', 'formula' => 'ratio', 'is_active' => true,
            ]);
            return [$name => $field];
        });

        return [$director, $kadiv, $fields, ['kind' => 'kadiv', 'user_id' => $kadiv->id, 'month' => '2026-11']];
    }

    private function catalogItem($field, string $subject, array $data = [])
    {
        return \App\Models\ReportTemplateItem::create($data + [
            'subject_key' => $subject, 'period_month' => '2026-11-01', 'field_id' => $field->id,
            'is_kpi' => true, 'weight' => 100, 'formula' => 'ratio', 'rollup' => 'self',
        ]);
    }

    public function test_archive_keeps_existing_scores_upload_columns_and_snapshot_but_hides_new_choices(): void
    {
        [$director, $kadiv, $fields, $ctx] = $this->catalogFixture();
        $field = $fields['A'];
        $this->catalogItem($field, 'user:'.$kadiv->id, ['activated_at' => now()]);
        $this->catalogItem($field, 'role:fo', ['activated_at' => now()]);
        DB::table('report_targets')->insert(['field_id' => $field->id, 'period_month' => '2026-11-01', 'subject_type' => 'user', 'subject_id' => $kadiv->id, 'target' => 100, 'actual' => 75]);
        DB::table('kpi_result_snapshots')->insert(['period_month' => '2026-10-01', 'role' => 'kadiv', 'user_id' => $kadiv->id, 'user_name' => $kadiv->name, 'username' => $kadiv->username, 'payload' => '{"score":0.75}', 'finalized_at' => now()]);
        $snapshot = DB::table('kpi_result_snapshots')->first();
        $results = app(\App\Services\KpiResultService::class);
        $before = $results->forPersons('kadiv', Carbon::parse('2026-11-01'))['rows'];
        $this->assertNotEmpty($before);
        $roleSpecs = $results->specs('fo', Carbon::parse('2026-11-01'));
        $columns = fn () => app(\App\Services\PersonTargetService::class)->columnsByUser(
            app(\App\Services\PersonTargetService::class)->itemsByUser(collect([$kadiv]), Carbon::parse('2026-11-01'))
        );
        $beforeColumns = $columns();
        $this->assertNotEmpty($beforeColumns);
        $this->actingAs($kadiv)->post(route('master.fields.archive', $field))->assertSessionHas('success');
        $this->assertTrue($field->fresh()->is_active);
        $this->assertNotNull($field->fresh()->archived_at);
        $this->assertEquals($before, $results->forPersons('kadiv', Carbon::parse('2026-11-01'))['rows']);
        $this->assertSame($roleSpecs, $results->specs('fo', Carbon::parse('2026-11-01')));
        $this->assertSame($beforeColumns, $columns());
        $this->assertEquals($snapshot, DB::table('kpi_result_snapshots')->first());
        $this->actingAs($director)->get(route('user-templates.index', $ctx))->assertOk()->assertSee('Indikator A')->assertSee('Diarsipkan dari katalog');
        $this->get(route('user-templates.index', array_replace($ctx, ['month' => '2026-12'])))->assertOk()->assertDontSee('Indikator A');
        $roleCtx = ['role' => 'fo', 'division' => 'finance', 'month' => '2026-11'];
        $this->actingAs($kadiv)->get(route('report-templates.index', $roleCtx))->assertOk()->assertSee('Indikator A')->assertSee('Diarsipkan dari katalog');
        $this->get(route('report-templates.index', array_replace($roleCtx, ['month' => '2026-12'])))->assertOk()->assertDontSee('Indikator A');
        $this->get(route('master.fields.index'))->assertOk()->assertDontSee('catalog_A');
        $this->get(route('master.fields.index', ['catalog' => 'archived']))->assertOk()->assertSee('catalog_A')->assertSee('Pulihkan');
        $this->post(route('master.fields.restore', $field))->assertSessionHas('success');
        $this->assertNull($field->fresh()->archived_at);
        $this->assertTrue($field->fresh()->is_active);
        $this->assertSame(2, \App\Models\ReportTemplateItem::count());
    }

    public function test_archive_permissions_inactive_guard_and_related_data_protection(): void
    {
        [$director, $kadiv, $fields] = $this->catalogFixture();
        $field = $fields['A'];
        $other = $this->user('catalog-other', ['kadiv']);
        $other->update(['division_id' => Division::create(['code' => 'hr', 'name' => 'HR'])->id]);
        $fo = $this->user('catalog-fo', ['fo']);
        foreach ([$director, $other, $fo] as $actor) {
            $this->actingAs($actor)->post(route('master.fields.archive', $field))->assertForbidden();
            $this->post(route('master.fields.restore', $field))->assertForbidden();
        }
        $this->catalogItem($field, 'user:'.$kadiv->id);
        $payload = fn ($f) => ['name' => $f->name, 'code' => $f->code, 'category_id' => $f->category_id, 'input_type' => 'number', 'input_source' => 'upload', 'formula' => 'ratio', 'is_active' => 0];
        $this->actingAs($kadiv)->put(route('master.fields.update', $field), $payload($field))->assertSessionHas('error');
        $this->assertTrue($field->fresh()->is_active);
        $this->delete(route('master.fields.destroy', $field))->assertSessionHas('error');
        $this->assertModelExists($field);
        foreach (['daily_report_fo_details', 'role_daily_report_entries', 'role_daily_report_attachments', 'report_targets'] as $table) {
            $f = $fields['B'];
            $record = ['field_id' => $f->id];
            if ($table === 'report_targets') $record += ['period_month' => '2026-11-01', 'subject_type' => 'user', 'subject_id' => $kadiv->id];
            DB::table($table)->insert($record);
            $this->put(route('master.fields.update', $f), $payload($f))->assertSessionHas('error');
            $this->assertTrue($f->fresh()->is_active);
            DB::table($table)->delete();
        }
        $this->put(route('master.fields.update', $fields['C']), $payload($fields['C']))->assertSessionHas('success');
        $this->assertFalse($fields['C']->fresh()->is_active);
        $super = $this->user('catalog-super', ['superadmin']);
        $this->actingAs($super)->post(route('master.fields.archive', $field))->assertSessionHas('success');
        $this->post(route('master.fields.restore', $field))->assertSessionHas('success');
    }

    public function test_stale_archived_selection_is_rejected_and_existing_draft_can_activate(): void
    {
        [$director, $kadiv, $fields, $ctx] = $this->catalogFixture();
        $field = $fields['A'];
        $this->actingAs($kadiv)->post(route('master.fields.archive', $field));
        $row = ['use' => 1, 'kpi' => 1, 'weight' => 100, 'formula' => 'ratio'];
        $this->actingAs($director)->post(route('user-templates.save'), $ctx + ['items' => [$field->id => $row]])->assertSessionHasErrors('items');
        $roleCtx = ['role' => 'fo', 'division' => 'finance', 'month' => '2026-11'];
        $this->actingAs($kadiv)->post(route('report-templates.save'), $roleCtx + ['items' => [$field->id => $row]])->assertSessionHasErrors('items');
        $this->assertSame(0, \App\Models\ReportTemplateItem::count());
        $item = $this->catalogItem($field, 'user:'.$kadiv->id);
        $roleItem = $this->catalogItem($field, 'role:fo');
        $this->actingAs($director)->post(route('user-templates.save'), $ctx + ['items' => [$field->id => $row]])->assertSessionHasNoErrors();
        $this->post(route('user-templates.activate'), $ctx)->assertSessionHas('success');
        $this->actingAs($kadiv)->post(route('report-templates.save'), $roleCtx + ['items' => [$field->id => $row]])->assertSessionHasNoErrors();
        $this->post(route('report-templates.activate'), $roleCtx)->assertSessionHas('success');
        $this->assertNotNull($item->fresh()->activated_at);
        $this->assertNotNull($roleItem->fresh()->activated_at);
        $super = $this->user('catalog-reopen', ['superadmin']);
        $this->actingAs($super)->post(route('report-templates.reopen'), $roleCtx)->assertSessionHas('success');
        $this->assertNull($roleItem->fresh()->activated_at);
    }

    public function test_copy_skips_archived_and_dependent_fields_for_person_and_role_templates(): void
    {
        [$director, $kadiv, $fields, $ctx] = $this->catalogFixture();
        foreach (['user:'.$kadiv->id, 'role:fo'] as $subject) {
            $this->catalogItem($fields['A'], $subject, ['selection_priority' => 4]);
            $this->catalogItem($fields['B'], $subject, ['is_kpi' => false]);
            $this->catalogItem($fields['C'], $subject, ['limit_mode' => 'percent_of', 'limit_base_field_id' => $fields['B']->id, 'limit_value' => 10]);
        }
        $this->actingAs($kadiv)->post(route('master.fields.archive', $fields['B']));
        $next = array_replace($ctx, ['month' => '2026-12']);
        $this->actingAs($director)->post(route('user-templates.copy'), $next)->assertSessionHas('success')->assertSessionHas('warning', fn ($text) => str_starts_with($text, '2 item'));
        $roleCtx = ['role' => 'fo', 'division' => 'finance', 'month' => '2026-12'];
        $this->actingAs($kadiv)->post(route('report-templates.copy'), $roleCtx)->assertSessionHas('success')->assertSessionHas('warning');
        $copied = \App\Models\ReportTemplateItem::forMonth(Carbon::parse('2026-12-01'))->get();
        $this->assertCount(2, $copied);
        foreach ($copied as $item) {
            $this->assertSame($fields['A']->id, $item->field_id);
            $this->assertSame(4, $item->selection_priority);
            $this->assertNull($item->activated_at);
        }
        $this->assertSame(6, \App\Models\ReportTemplateItem::forMonth(Carbon::parse('2026-11-01'))->count());
    }

    public function test_newly_checked_items_sort_within_groups_after_save_without_weight_edit_reordering(): void
    {
        [$director, $kadiv, $fields, $ctx] = $this->catalogFixture();
        $getOrder = fn ($context) => $this->get(route('user-templates.index', $context))->assertOk()->viewData('fields')->keys()->all();
        $ids = $fields->map->id;
        $this->actingAs($director);
        $this->assertSame($ids->values()->all(), $getOrder($ctx));
        $items = [$ids['C'] => ['use' => 1, 'kpi' => 1, 'weight' => 50, 'formula' => 'ratio']];
        $this->post(route('user-templates.save'), $ctx + ['items' => $items, 'selection_order' => [$ids['C']]])->assertSessionHasNoErrors();
        $this->assertSame([$ids['C'], $ids['A'], $ids['B'], $ids['D']], $getOrder($ctx));
        $items[$ids['D']] = ['use' => 1, 'kpi' => 1, 'weight' => 50, 'formula' => 'ratio'];
        $this->post(route('user-templates.save'), $ctx + ['items' => $items, 'selection_order' => [$ids['D']]])->assertSessionHasNoErrors();
        $order = [$ids['D'], $ids['C'], $ids['A'], $ids['B']];
        $this->assertSame($order, $getOrder($ctx));
        $items[$ids['C']]['weight'] = 40;
        $items[$ids['D']]['weight'] = 60;
        $this->post(route('user-templates.save'), $ctx + ['items' => $items])->assertSessionHasNoErrors();
        $this->assertSame($order, $getOrder($ctx));
        $invalid = $items;
        $invalid[$ids['C']]['weight'] = 101;
        $this->post(route('user-templates.save'), $ctx + ['items' => $invalid, 'selection_order' => [$ids['C']]])->assertSessionHasErrors();
        $this->assertSame($order, $getOrder($ctx));
        $this->post(route('user-templates.activate'), $ctx)->assertSessionHas('success');
        $this->assertSame($order, $getOrder($ctx));
        $items[$ids['A']] = ['use' => 1];
        $items[$ids['B']] = ['use' => 1];
        $this->post(route('user-templates.save'), $ctx + ['items' => $items, 'selection_order' => [$ids['A'], $ids['B']]])->assertSessionHasNoErrors();
        $this->assertSame([$ids['D'], $ids['C'], $ids['B'], $ids['A']], $getOrder($ctx));
        $items[$ids['A']]['kpi'] = 1;
        $items[$ids['A']]['formula'] = 'ratio';
        $this->post(route('user-templates.save'), $ctx + ['items' => $items, 'selection_order' => [$ids['A']]])->assertSessionHasNoErrors();
        $this->assertSame([$ids['A'], $ids['D'], $ids['C'], $ids['B']], $getOrder($ctx));
        $items[$ids['A']]['use'] = 0;
        $this->post(route('user-templates.save'), $ctx + ['items' => $items, 'selection_order' => [$ids['A']]])->assertSessionHasNoErrors();
        $this->assertSame([$ids['D'], $ids['C'], $ids['B'], $ids['A']], $getOrder($ctx));
        $this->assertSame($ids->values()->all(), $getOrder(array_replace($ctx, ['month' => '2026-12'])));
        $other = $this->user('catalog-second', ['kadiv']); $other->update(['division_id' => $kadiv->division_id]);
        $this->assertSame($ids->values()->all(), $getOrder(array_replace($ctx, ['user_id' => $other->id])));
        $this->assertSame([0, 1, 2, 3], \App\Models\ReportField::orderBy('id')->pluck('order')->all());
    }

    public function test_role_ordering_is_scoped_and_invalid_priority_metadata_cannot_write(): void
    {
        [$director, $kadiv, $fields, $ctx] = $this->catalogFixture();
        $roleCtx = ['role' => 'fo', 'division' => 'finance', 'month' => '2026-11'];
        $ids = $fields->map->id;
        $items = [$ids['B'] => ['use' => 1, 'kpi' => 1, 'formula' => 'ratio'], $ids['D'] => ['use' => 1, 'kpi' => 1, 'formula' => 'ratio']];
        $this->actingAs($kadiv)->post(route('report-templates.save'), $roleCtx + ['items' => $items, 'selection_order' => [$ids['B'], $ids['D']]])->assertSessionHasNoErrors();
        $this->assertSame([$ids['D'], $ids['B'], $ids['A'], $ids['C']], $this->get(route('report-templates.index', $roleCtx))->assertOk()->viewData('fields')->keys()->all());
        $this->assertSame($ids->values()->all(), $this->get(route('report-templates.index', array_replace($roleCtx, ['role' => 'manager'])))->assertOk()->viewData('fields')->keys()->all());
        $bad = ['items' => $items, 'selection_order' => [99999]];
        $before = \App\Models\ReportTemplateItem::all()->toArray();
        $this->post(route('report-templates.save'), $roleCtx + $bad)->assertSessionHasErrors('selection_order');
        $this->actingAs($director)->post(route('user-templates.save'), $ctx + $bad)->assertSessionHasErrors('selection_order');
        $foreignDivision = Division::create(['code' => 'hr', 'name' => 'HR']);
        $foreign = \App\Models\ReportField::create(['name' => 'HR only', 'code' => 'catalog_foreign', 'category_id' => $fields['A']->category_id,
            'owner_division_id' => $foreignDivision->id, 'input_type' => 'number', 'input_source' => 'upload', 'is_active' => true]);
        $bad['selection_order'] = [$foreign->id];
        $this->actingAs($kadiv)->post(route('report-templates.save'), $roleCtx + $bad)->assertSessionHasErrors('selection_order');
        $this->actingAs($director)->post(route('user-templates.save'), $ctx + $bad)->assertSessionHasErrors('selection_order');
        $this->assertSame($before, \App\Models\ReportTemplateItem::all()->toArray());
    }

    public function test_director_empty_catalog_explains_who_can_modify_masters(): void
    {
        [$director, $kadiv, $fields, $ctx] = $this->catalogFixture();
        \App\Models\ReportField::query()->update(['archived_at' => now()]);
        $this->actingAs($director)->get(route('user-templates.index', $ctx))->assertOk()
            ->assertSee('Belum ada indikator yang tersedia')->assertSee('Gunakan Tambah Indikator')->assertSee('Untuk perubahan master indikator, hubungi Superadmin.');
    }

    public function test_catalog_migration_rolls_back_without_changing_existing_template_data(): void
    {
        [$director, $kadiv, $fields] = $this->catalogFixture();
        $item = $this->catalogItem($fields['A'], 'user:'.$kadiv->id);
        $migration = require database_path('migrations/2026_11_17_000001_add_catalog_archive_and_template_selection_priority.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('report_fields', 'archived_at'));
        $this->assertFalse(Schema::hasColumn('report_template_items', 'selection_priority'));
        $migration->up();
        $this->assertNull($fields['A']->fresh()->archived_at);
        $this->assertNull($item->fresh()->selection_priority);
        $this->assertSame(100.0, $item->fresh()->weight);
    }

    private function compositionOptions(string $html, string $name): array
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $nodes = (new \DOMXPath($document))->query('//form[@data-composition-filter]//select[@name="'.$name.'"]/option');

        return array_values(array_filter(array_map(fn ($node) => $node->getAttribute('value'), iterator_to_array($nodes)), fn ($value) => $value !== ''));
    }

    public function test_directors_and_ketua_only_get_eligible_kadiv_composition_choices(): void
    {
        $finance = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $opr = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $first = $this->user('A-Kadiv', ['kadiv']); $first->update(['division_id' => $finance->id]);
        $second = $this->user('B-Kadiv', ['kadiv']); $second->update(['division_id' => $opr->id]);
        $inactive = $this->user('Inactive-Kadiv', ['kadiv']); $inactive->update(['is_active' => false]);
        $this->user('Effective-AM', ['kadiv', 'manager']);
        $staff = $this->user('Staff', ['staff']); $staff->update(['division_id' => $finance->id]);

        foreach (['direktur_utama', 'direktur_bisnis', 'direktur_operasional', 'ketua'] as $role) {
            $actor = $this->user('leader-'.$role, [$role]);
            $this->actingAs($actor)->withoutVite();
            $response = $this->get(route('kpi-compositions.index', ['month' => '2026-11']));
            $response->assertOk()->assertViewHas('role', 'kadiv')->assertViewHas('person', fn ($p) => $p->id === $first->id);
            $this->assertSame(['kadiv'], $this->compositionOptions($response->getContent(), 'role'));
            $this->assertSame([(string) $first->id, (string) $second->id], $this->compositionOptions($response->getContent(), 'user_id'));
            if ($role === 'ketua') $response->assertDontSee('href="'.route('user-templates.index'), false);
            $this->post(route('kpi-compositions.save'), ['role' => 'kadiv', 'user_id' => $first->id, 'month' => '2026-11', 'task_percent' => 40])->assertRedirect()->assertSessionHasNoErrors();
            foreach (['fo', 'manager', 'korwil', 'staff'] as $denied) {
                $this->get(route('kpi-compositions.index', ['role' => $denied]))->assertForbidden();
                $this->post(route('kpi-compositions.save'), ['role' => $denied, 'user_id' => $staff->id, 'month' => '2026-11', 'task_percent' => 99])->assertForbidden();
            }
        }
        $this->assertSame(1, KpiComposition::count());
        $this->assertSame(40.0, KpiComposition::first()->task_percent);
    }

    public function test_composition_staff_people_are_scoped_by_division_effective_role_and_active_status(): void
    {
        $finance = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $opr = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $kadiv = $this->user('finance-kadiv', ['kadiv']); $kadiv->update(['division_id' => $finance->id]);
        $own = $this->user('own-staff', ['staff']); $own->update(['division_id' => $finance->id]);
        $outside = $this->user('outside-staff', ['staff']); $outside->update(['division_id' => $opr->id]);
        $inactive = $this->user('inactive-staff', ['staff']); $inactive->update(['division_id' => $finance->id, 'is_active' => false]);
        $manager = $this->user('staff-with-manager', ['staff', 'manager']); $manager->update(['division_id' => $finance->id]);
        $alsoKadiv = $this->user('staff-with-kadiv', ['staff', 'kadiv']); $alsoKadiv->update(['division_id' => $finance->id]);
        $this->actingAs($kadiv)->withoutVite();
        $response = $this->get(route('kpi-compositions.index', ['role' => 'staff']));
        $response->assertOk()->assertViewHas('person', fn ($p) => $p->id === $own->id);
        $this->assertSame(['fo', 'manager', 'korwil', 'staff'], $this->compositionOptions($response->getContent(), 'role'));
        $this->assertSame([(string) $own->id], $this->compositionOptions($response->getContent(), 'user_id'));
        foreach ([$outside, $inactive, $manager, $alsoKadiv] as $denied) {
            $this->get(route('kpi-compositions.index', ['role' => 'staff', 'user_id' => $denied->id]))->assertForbidden();
            $this->post(route('kpi-compositions.save'), ['role' => 'staff', 'user_id' => $denied->id, 'month' => '2026-11', 'task_percent' => 40])->assertForbidden();
        }
        $this->get(route('kpi-compositions.index', ['role' => 'kadiv']))->assertForbidden();
        $this->post(route('kpi-compositions.save'), ['role' => 'staff', 'user_id' => $own->id, 'month' => '2026-11', 'task_percent' => 40])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('user:'.$own->id, KpiComposition::first()->subject_key);
    }

    public function test_superadmin_person_lists_do_not_mix_staff_and_kadiv_and_secondary_roles_keep_access(): void
    {
        $division = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $staff = $this->user('plain-staff', ['staff']); $staff->update(['division_id' => $division->id]);
        $kadiv = $this->user('plain-kadiv', ['kadiv']); $kadiv->update(['division_id' => $division->id]);
        $admin = $this->user('composition-admin', ['superadmin']);
        $this->actingAs($admin)->withoutVite();
        foreach (['staff' => $staff, 'kadiv' => $kadiv] as $role => $person) {
            $response = $this->get(route('kpi-compositions.index', ['role' => $role]));
            $response->assertOk();
            $this->assertSame(['fo', 'manager', 'korwil', 'staff', 'kadiv'], $this->compositionOptions($response->getContent(), 'role'));
            $this->assertSame([(string) $person->id], $this->compositionOptions($response->getContent(), 'user_id'));
        }
        $this->get(route('kpi-compositions.index'))->assertOk()->assertViewHas('role', 'fo');
        $dual = $this->user('dual-leader-kadiv', ['kadiv', 'direktur_utama']); $dual->update(['division_id' => $division->id]);
        $this->actingAs($dual);
        $response = $this->get(route('kpi-compositions.index'));
        $response->assertOk()->assertViewHas('role', 'fo');
        $this->assertSame(['fo', 'manager', 'korwil', 'staff', 'kadiv'], $this->compositionOptions($response->getContent(), 'role'));
    }

    public function test_empty_composition_people_show_help_without_enabling_save(): void
    {
        $actor = $this->user('empty-director', ['direktur_utama']);
        $inactive = $this->user('only-inactive-kadiv', ['kadiv']); $inactive->update(['is_active' => false]);
        $this->actingAs($actor)->withoutVite();
        $this->get(route('kpi-compositions.index'))->assertOk()->assertSee('Belum ada Kadiv aktif yang dapat diatur')->assertDontSee('Simpan komposisi');
        $this->post(route('kpi-compositions.save'), ['role' => 'kadiv', 'month' => '2026-11', 'task_percent' => 50])->assertStatus(422);
        $this->assertSame(0, KpiComposition::count());
    }

    public function test_kadiv_only_receive_and_decide_korwil_requests_for_the_task_division(): void
    {
        $finance = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $opr = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $finKadiv = $this->user('fin-evaluator', ['kadiv']); $finKadiv->update(['division_id' => $finance->id]);
        $oprKadiv = $this->user('opr-evaluator', ['kadiv']); $oprKadiv->update(['division_id' => $opr->id]);
        $korwil = $this->user('scoped-korwil', ['manager', 'korwil']);
        $korwil->update(['division_id' => $finance->id]); // The worker's division must not determine the evaluator.
        $outside = $this->entry($korwil, 'self', 'checklist', $opr);
        $outside->taskAssignee->task->update(['title' => 'OPR approval request', 'created_by' => $finKadiv->id]);
        $own = $this->entry($korwil, 'self', 'checklist', $finance);
        $own->taskAssignee->task->update(['title' => 'Finance approval request']);
        foreach ([$outside, $own] as $e) $e->update(['value_checklist' => true, 'submitted_at' => now()]);
        $validation = app(TaskValidationService::class);
        $this->assertFalse($validation->canApprove($finKadiv, $outside));
        $this->assertTrue($validation->canApprove($oprKadiv, $outside));
        $this->assertTrue($validation->canViewEntry($finKadiv, $outside)); // Creator visibility remains separate.
        $this->actingAs($finKadiv)->withoutVite();
        $this->get(route('task-approve-queue.index'))->assertOk()->assertSee('Finance approval request')->assertDontSee('OPR approval request');
        $this->get(route('task-approve-queue.index', ['search' => 'Finance approval']))
            ->assertOk()->assertSee('Finance approval request')->assertDontSee('OPR approval request');
        $this->get(route('task-approve-queue.index', ['group_by' => 'task']))
            ->assertOk()->assertSee('Per tugas')->assertSee('Finance approval request')->assertDontSee('OPR approval request');
        $this->post(route('task-approve-queue.bulk-approve'), ['entry_ids' => [$outside->id], 'result' => 'approved'])->assertRedirect()->assertSessionHas('error');
        $this->post(route('task-check-queue.bulk-check'), ['entry_ids' => [$outside->id], 'result' => 'checked'])->assertRedirect();
        $this->assertSame('pending', $outside->fresh()->validation_status);
        $this->assertNull($outside->fresh()->approved_by);
        $this->assertSame(0, \App\Models\TaskStatusLog::count());
        $this->actingAs($oprKadiv);
        $this->get(route('task-approve-queue.index'))->assertOk()->assertSee('OPR approval request')->assertDontSee('Finance approval request');
        $this->post(route('task-approve-queue.bulk-approve'), ['entry_ids' => [$outside->id], 'result' => 'approved'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('approved', $outside->fresh()->validation_status);
        $this->assertSame('pending', $own->fresh()->validation_status);
    }

    public function test_supervisor_input_and_batch_cannot_bypass_kadiv_division_scope(): void
    {
        $finance = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $opr = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $actor = $this->user('supervisor-fin', ['kadiv']); $actor->update(['division_id' => $finance->id]);
        $worker = $this->user('supervisor-korwil', ['manager', 'korwil']);
        $own = $this->entry($worker, 'supervisor', 'checklist', $finance);
        $own->taskAssignee->task->update(['title' => 'Finance supervisor input']);
        $outside = $this->entry($worker, 'supervisor', 'checklist', $opr);
        $outside->taskAssignee->task->update(['title' => 'OPR supervisor input']);
        $this->actingAs($actor)->withoutVite();
        $this->get(route('tasks.supervisor'))->assertOk()->assertSee('Finance supervisor input')->assertDontSee('OPR supervisor input');
        $this->get(route('task-entries.edit', $outside))->assertForbidden();
        $this->put(route('task-entries.update', $outside), ['result' => 'approved'])->assertForbidden();
        $this->post(route('tasks.supervisor.store'), ['selected_count' => 2, 'entries' => [
            $own->id => ['result' => 'approved'], $outside->id => ['result' => 'approved'],
        ]])->assertForbidden();
        $this->assertSame('pending', $own->fresh()->validation_status); // The earlier allowed row rolls back.
        $this->assertNull($own->fresh()->filled_by);
        $this->assertSame('pending', $outside->fresh()->validation_status);
        $this->post(route('tasks.supervisor.store'), ['selected_count' => 1, 'entries' => [$own->id => ['result' => 'approved']]])->assertRedirect();
        $this->assertSame('approved', $own->fresh()->validation_status);
        $this->assertSame($actor->id, $own->fresh()->filled_by);
    }

    public function test_supervisor_input_page_filters_by_division_and_groups_by_task_or_person(): void
    {
        $finance = Division::create(['name' => 'Finance filter', 'code' => 'finance-filter']);
        $opr = Division::create(['name' => 'Operasional filter', 'code' => 'opr-filter']);
        $am = $this->user('supervisor-filter-am', ['manager']);
        $fo = $this->user('supervisor-filter-fo', ['fo']);
        $financeEntry = $this->entry($fo, 'supervisor', 'checklist', $finance);
        $financeEntry->taskAssignee->task->update(['title' => 'Finance task filter']);
        $oprEntry = $this->entry($fo, 'supervisor', 'checklist', $opr);
        $oprEntry->taskAssignee->task->update(['title' => 'Operasional task filter']);

        $this->actingAs($am)->withoutVite()
            ->get(route('tasks.supervisor', ['division_id' => $finance->id, 'group_by' => 'task']))
            ->assertOk()->assertSee('Finance task filter')->assertDontSee('Operasional task filter')
            ->assertSee('Kelompokkan')->assertSee('Per tugas');

        $this->get(route('tasks.supervisor', ['group_by' => 'person']))
            ->assertOk()->assertSee('Finance task filter')->assertSee('Operasional task filter')
            ->assertSee('Per orang');
    }

    public function test_staff_evaluation_requires_both_worker_and_task_division_and_missing_divisions_are_not_a_match(): void
    {
        $finance = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $opr = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $actor = $this->user('staff-fin-kadiv', ['kadiv']); $actor->update(['division_id' => $finance->id]);
        $oprKadiv = $this->user('staff-opr-kadiv', ['kadiv']); $oprKadiv->update(['division_id' => $opr->id]);
        $worker = $this->user('scoped-staff', ['staff']); $worker->update(['division_id' => $finance->id]);
        $validation = app(TaskValidationService::class);
        $outside = $this->entry($worker, 'self', 'checklist', $opr);
        $this->assertFalse($validation->isEvaluator($actor, $outside));
        $this->assertFalse($validation->isEvaluator($oprKadiv, $outside));
        $own = $this->entry($worker, 'self', 'checklist', $finance);
        $this->assertTrue($validation->isEvaluator($actor, $own));
        $legacy = $this->entry($worker);
        $this->assertFalse($validation->isEvaluator($actor, $legacy));
        $noDivision = $this->user('no-division-kadiv', ['kadiv']);
        $korwil = $this->user('legacy-korwil', ['manager', 'korwil']);
        $this->assertFalse($validation->isEvaluator($noDivision, $this->entry($korwil)));
        $this->assertFalse($validation->isEvaluator($noDivision, $this->entry($korwil, 'self', 'checklist', $finance)));
        $admin = $this->user('scope-admin', ['superadmin']);
        $this->assertTrue($validation->isEvaluator($admin, $legacy));
    }

    public function test_leader_superadmin_and_secondary_role_authority_are_preserved(): void
    {
        $finance = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $opr = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $korwil = $this->user('leader-korwil', ['manager', 'korwil']);
        $entry = $this->entry($korwil, 'self', 'checklist', $opr);
        $validation = app(TaskValidationService::class);
        foreach (['ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional', 'superadmin'] as $role) {
            $leader = $this->user('scope-'.$role, [$role]);
            $this->assertTrue($validation->isEvaluator($leader, $entry));
            $this->assertTrue($validation->isEvaluator($leader, $this->entry($korwil)));
        }
        $dual = $this->user('dual-scope-leader', ['kadiv', 'direktur_utama']); $dual->update(['division_id' => $finance->id]);
        $this->assertTrue($validation->isEvaluator($dual, $entry));
        $am = $this->user('dual-am-kadiv', ['manager', 'kadiv']); $am->update(['division_id' => $finance->id]);
        $fo = $this->user('scope-fo', ['fo']);
        $this->assertTrue($validation->isEvaluator($am, $this->entry($fo, 'self', 'checklist', $opr)));
        $this->assertFalse($validation->isEvaluator($korwil, $entry));
    }

    public function test_entry_attachments_do_not_grant_other_divisions_evaluator_access(): void
    {
        Storage::fake('local');
        $finance = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $opr = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $actor = $this->user('file-fin-kadiv', ['kadiv']); $actor->update(['division_id' => $finance->id]);
        $evaluator = $this->user('file-opr-kadiv', ['kadiv']); $evaluator->update(['division_id' => $opr->id]);
        $owner = $this->user('file-korwil', ['manager', 'korwil']);
        $entry = $this->entry($owner, 'self', 'checklist', $opr);
        Storage::disk('local')->put('task-attachments/scope.txt', 'test evidence');
        $attachment = \App\Models\TaskAttachment::create(['task_entry_id' => $entry->id, 'file_path' => 'task-attachments/scope.txt', 'file_name' => 'scope.txt', 'file_size' => 13, 'uploaded_by' => $owner->id]);
        $this->actingAs($actor)->get(route('task-attachments.show', $attachment))->assertForbidden();
        $this->actingAs($evaluator)->get(route('task-attachments.show', $attachment))->assertDownload('scope.txt');
        $this->actingAs($owner)->get(route('task-attachments.show', $attachment))->assertDownload('scope.txt');
        $entry->taskAssignee->task->update(['created_by' => $actor->id]);
        $this->actingAs($actor)->get(route('task-attachments.show', $attachment))->assertDownload('scope.txt');
        $this->assertFalse(app(TaskValidationService::class)->isEvaluator($actor, $entry));
    }

    public function test_composition_save_is_idempotent_and_cannot_cross_kadiv_division(): void
    {
        $kadiv = $this->user('kadiv', ['kadiv']);
        $div = Division::create(['code' => 'finance', 'name' => 'Finance']);
        $kadiv->update(['division_id' => $div->id]);
        $this->actingAs($kadiv);
        foreach ([10, 20] as $percent) {
            $this->post(route('kpi-compositions.save'), ['month' => '2026-11', 'role' => 'fo', 'division' => 'hr', 'task_percent' => $percent])->assertRedirect();
        }
        $this->assertSame(1, KpiComposition::count());
        $this->assertSame('finance', KpiComposition::first()->division);
        $this->assertSame(20.0, KpiComposition::first()->task_percent);
    }

    public function test_required_attachment_and_same_day_correction_are_enforced(): void
    {
        $fo = $this->user('fo', ['fo']);
        $entry = $this->entry($fo);
        $entry->taskAssignee->task->update(['attachment_policy' => 'required']);
        $this->actingAs($fo)->put(route('task-entries.update', $entry), [])->assertSessionHasErrors('attachment');
        $entry->taskAssignee->task->update(['attachment_policy' => 'optional']);
        $this->put(route('task-entries.update', $entry), [])->assertRedirect();
        $this->assertSame('pending', $entry->fresh()->validation_status);
        $this->assertSame($fo->id, $entry->fresh()->filled_by);
        $this->put(route('task-entries.update', $entry), [])->assertRedirect();
        Carbon::setTestNow('2026-11-14 10:00:00');
        $this->put(route('task-entries.update', $entry), [])->assertForbidden();
    }

    public function test_staff_has_no_four_division_requirement_and_snapshot_keeps_baskets(): void
    {
        $staff = $this->user('staff', ['staff']);
        $hr = Division::create(['code' => 'support', 'name' => 'Support']);
        $staff->update(['division_id' => $hr->id]);
        KpiComposition::create(['subject_key' => 'user:'.$staff->id, 'period_month' => '2026-11-01', 'division' => 'support', 'task_percent' => 40]);
        $e = $this->entry($staff, 'self', 'numeric', $hr);
        $e->taskAssignee->task->update(['repeat_mode' => 'cumulative']);
        $e->taskAssignee->update(['weight_percent' => 40]);
        $e->update(['validation_status' => 'approved', 'value_number' => 97.5]);
        $row = app(KpiCalculator::class)->scoreUser([
            ['field_id' => 1, 'division' => 'support', 'formula' => 'ratio', 'weight' => 48],
            ['field_id' => 2, 'division' => 'support', 'formula' => 'ratio', 'weight' => 12],
        ], [1 => ['value' => 100, 'target' => 100], 2 => ['value' => 90, 'target' => 100]], []);
        $composition = app(KpiCompositionService::class)->forUser($staff, 'staff', Carbon::parse('2026-11-01'), $row);
        $this->assertEqualsWithDelta(.978, $composition['total'], 1e-12);
        $record = ['user' => $staff, 'branch' => 'HR', 'branch_id' => null, 'am' => '-', 'korwil' => '-', 'fo_count' => 0, 'divisions' => [], 'items' => [],
            'total' => ['percent' => 97.8, 'scored' => true], 'excluded' => 0, 'coverage' => null, 'composition' => $composition];
        $mapper = app(\App\Services\Scoring\KpiSnapshotMapper::class);
        $stored = json_decode(json_encode($mapper->toRecord($record)), true);
        $this->assertEquals($composition, $mapper->fromRecord($stored)['composition']);
    }

    public function test_am_can_submit_mixed_inline_decisions_without_opening_each_fo(): void
    {
        $fo = $this->user('fo', ['fo']);
        $am = $this->user('am', ['manager']);
        $accepted = $this->entry($fo, 'supervisor');
        $rejected = $this->entry($fo, 'supervisor');
        $untouched = $this->entry($fo, 'supervisor');
        $this->actingAs($am)->get(route('tasks.supervisor'))->assertOk()->assertSee('Terima yang tampil')->assertSee('selected_count');
        $this->post(route('tasks.supervisor.store'), ['selected_count' => 2, 'entries' => [
            $accepted->id => ['result' => 'approved'], $rejected->id => ['result' => 'rejected', 'reason' => 'Tidak selesai'], $untouched->id => ['result' => ''],
        ]])->assertRedirect(route('tasks.supervisor'))->assertSessionHasNoErrors();
        $this->assertSame('approved', $accepted->fresh()->validation_status);
        $this->assertSame('rejected', $rejected->fresh()->validation_status);
        $this->assertSame('pending', $untouched->fresh()->validation_status);
        $this->assertSame($am->id, $accepted->fresh()->filled_by);
        $this->assertSame($fo->id, $accepted->fresh()->taskAssignee->user_id);
    }

    public function test_invalid_bulk_row_rolls_back_all_decisions_and_uploaded_files(): void
    {
        Storage::fake('local');
        $fo = $this->user('fo', ['fo']);
        $am = $this->user('am', ['manager']);
        $first = $this->entry($fo, 'supervisor');
        $second = $this->entry($fo, 'supervisor');
        $this->actingAs($am)->post(route('tasks.supervisor.store'), ['selected_count' => 2, 'entries' => [
            $first->id => ['result' => 'approved', 'attachment' => UploadedFile::fake()->create('proof.any', 1)], $second->id => ['result' => 'rejected'],
        ]])->assertSessionHasErrors('entries.'.$second->id.'.reason');
        $this->assertSame('pending', $first->fresh()->validation_status);
        $this->assertSame('pending', $second->fresh()->validation_status);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, DB::table('task_attachments')->count());
    }

    public function test_bulk_submission_rejects_other_branches_and_incomplete_payload(): void
    {
        $fo = $this->user('fo', ['fo']);
        $outside = $this->user('outside', ['fo']);
        $am = $this->user('am', ['manager']);
        DB::table('branch_users')->where('user_id', $outside->id)->update(['branch_id' => 2]);
        $first = $this->entry($fo, 'supervisor');
        $second = $this->entry($outside, 'supervisor');
        $this->actingAs($am)->post(route('tasks.supervisor.store'), ['selected_count' => 2, 'entries' => [
            $first->id => ['result' => 'approved'], $second->id => ['result' => 'approved'],
        ]])->assertForbidden();
        $this->assertSame('pending', $first->fresh()->validation_status);
        $this->post(route('tasks.supervisor.store'), ['selected_count' => 2, 'entries' => [$first->id => ['result' => 'approved']]])->assertSessionHasErrors('entries');
        $this->assertSame('pending', $first->fresh()->validation_status);
    }

    public function test_kadiv_can_set_personal_weights_without_changing_other_people_or_divisions(): void
    {
        $kadiv = $this->user('kadiv', ['kadiv']);
        $fo = $this->user('fo', ['fo']);
        $other = $this->user('other', ['fo']);
        $finance = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $hr = Division::create(['name' => 'HR', 'code' => 'hr']);
        $kadiv->update(['division_id' => $finance->id]);
        $a = $this->entry($fo, 'self', 'numeric', $finance)->taskAssignee;
        $b = $this->entry($fo, 'self', 'numeric', $finance)->taskAssignee;
        $outside = $this->entry($fo, 'self', 'numeric', $hr)->taskAssignee;
        $outside->task->update(['title' => 'Other division task']);
        $a->update(['weight_percent' => 6]);
        $b->update(['weight_percent' => 4]);
        $otherAssignment = TaskAssignee::create(['task_id' => $a->task_id, 'user_id' => $other->id, 'weight_percent' => 6]);
        KpiComposition::create(['subject_key' => 'role:fo', 'period_month' => '2026-11-01', 'division' => 'finance', 'task_percent' => 10]);
        $this->actingAs($kadiv)->get(route('tasks.assigned'))->assertOk()->assertSee('Atur Bobot Personal');
        $this->get(route('tasks.weight-reinput', ['user' => $fo->id, 'month' => '2026-11']))->assertOk()->assertSee('Bobot Personal')->assertDontSee('Other division task');
        $this->put(route('tasks.weight-reinput.update', $fo), ['month' => '2026-11', 'weights' => [$a->id => 8, $b->id => 2], 'targets' => [$a->id => 80]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('8.00', $a->fresh()->weight_percent);
        $this->assertSame('2.00', $b->fresh()->weight_percent);
        $this->assertSame('80.00', $a->fresh()->individual_target);
        $this->assertSame('6.00', $otherAssignment->fresh()->weight_percent);
        $this->assertSame('10.00', $outside->fresh()->weight_percent);
        $this->assertNull($a->task->fresh()->default_weight);
        $this->put(route('tasks.weight-reinput.update', $fo), ['month' => '2026-11', 'weights' => [$a->id => 9, $b->id => 2]])->assertSessionHasErrors('weights');
        $this->assertSame('8.00', $a->fresh()->weight_percent);
        $this->put(route('tasks.weight-reinput.update', $fo), ['month' => '2026-11', 'weights' => [$a->id => 8, $b->id => 2, $outside->id => 0]])->assertSessionHasErrors('weights');
        $this->assertSame('10.00', $outside->fresh()->weight_percent);
        $this->put(route('tasks.weight-reinput.update', $fo), ['month' => '2026-11', 'weights' => [$a->id => 8, $b->id => 2], 'targets' => [$outside->id => 1]])->assertSessionHasErrors('weights');
        $a->task->update(['created_by' => $kadiv->id, 'default_weight' => 6]);
        $this->put(route('tasks.update', $a->task_id), ['title' => 'Updated default', 'division_scope' => $finance->id, 'default_weight' => 7])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('8.00', $a->fresh()->weight_percent);
        $this->assertSame('7.00',$otherAssignment->fresh()->weight_percent);
        $this->actingAs($fo)->get(route('tasks.weight-reinput',$fo))->assertForbidden();
    }

    public function test_empty_task_core_can_be_edited_by_its_kadiv_creator(): void
    {
        $division = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $kadiv = $this->user('edit-kadiv', ['kadiv']);
        $kadiv->update(['division_id' => $division->id]);
        $entry = $this->entry($this->user('edit-fo', ['fo']), 'self', 'numeric', $division);
        $task = $entry->taskAssignee->task;
        $task->update(['created_by' => $kadiv->id]);
        $this->actingAs($kadiv)->get(route('tasks.edit', $task))->assertOk()->assertSee('Pengaturan inti masih dapat diubah');
        $this->put(route('tasks.update', $task), [
            'title' => $task->title, 'division_scope' => $division->id,
            'tracking_mode' => 'checklist', 'input_by' => 'supervisor', 'attachment_policy' => 'none',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('checklist', $task->fresh()->tracking_mode);
        $this->assertSame('supervisor', $task->fresh()->input_by);
        $this->assertTrue($entry->fresh()->exists);
    }

    public function test_any_report_including_zero_false_attachment_or_decision_locks_core(): void
    {
        $entry = $this->entry($this->user('lock-fo', ['fo']), 'self', 'numeric');
        $task = $entry->taskAssignee->task;
        $service = app(\App\Services\TaskEditService::class);
        foreach ([['value_number' => 0], ['value_checklist' => false], ['submitted_at' => now()],
            ['validation_status' => 'rejected'], ['validation_status' => 'checked'], ['validation_status' => 'approved']] as $data) {
            $entry->update(array_merge(['value_number' => null, 'value_checklist' => null, 'submitted_at' => null, 'validation_status' => 'pending'], $data));
            $this->assertStringContainsString('Laporan sudah ada isinya', $service->lockReason($task));
        }
        $entry->update(['validation_status' => 'pending']);
        $entry->attachments()->create(['file_path' => 'test.pdf', 'file_name' => 'test.pdf']);
        $this->assertNotNull($service->lockReason($task));
        try {
            $service->update($task, ['tracking_mode' => 'checklist', 'title' => 'Must not save']);
            $this->fail('Filled report must block structural edits.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('task', $e->errors());
        }
        $this->assertSame('numeric', $task->fresh()->tracking_mode);
        $this->assertSame('Test task', $task->fresh()->title);
        $service->update($task, ['title' => 'Safe title']);
        $this->assertSame('Safe title', $task->fresh()->title);
        $this->assertSame(1, $entry->attachments()->count());
    }

    public function test_report_from_another_recipient_and_month_also_locks_edit(): void
    {
        $entry = $this->entry($this->user('first-fo', ['fo']), 'self', 'numeric');
        $task = $entry->taskAssignee->task;
        $second = TaskAssignee::create(['task_id' => $task->id, 'user_id' => $this->user('second-fo', ['fo'])->id]);
        $second->entries()->create(['entry_date' => '2026-10-01', 'value_number' => 0, 'validation_status' => 'pending']);
        $this->assertNotNull(app(\App\Services\TaskEditService::class)->lockReason($task));
    }

    public function test_empty_schedule_is_rebuilt_when_mode_or_period_changes(): void
    {
        Schema::create('period_working_days', function (Blueprint $t) {
            $t->id(); $t->date('tanggal'); $t->timestamps();
        });
        DB::table('period_working_days')->insert([['tanggal' => '2026-11-13'], ['tanggal' => '2026-11-16'], ['tanggal' => '2026-11-17']]);
        $entry = $this->entry($this->user('schedule-fo', ['fo']), 'self', 'numeric');
        $task = $entry->taskAssignee->task;
        $service = app(\App\Services\TaskEditService::class);
        $service->update($task, ['repeat_mode' => 'daily_split', 'period_start' => '2026-11-13', 'period_end' => '2026-11-16']);
        $entries = $entry->taskAssignee->entries()->orderBy('entry_date')->get();
        $this->assertSame(['2026-11-13', '2026-11-16'], $entries->map(fn ($e) => $e->entry_date->toDateString())->all());
        $this->assertNull($service->lockReason($task->fresh()));
        $service->update($task, ['repeat_mode' => 'once']);
        $this->assertSame(1, $entry->taskAssignee->entries()->count());
        $this->assertNull($entry->taskAssignee->entries()->first()->entry_date);
    }

    public function test_locked_task_shows_reason_and_rejects_forged_structural_update(): void
    {
        $division = Division::create(['name' => 'Operations', 'code' => 'operations']);
        $kadiv = $this->user('locked-kadiv', ['kadiv']);
        $kadiv->update(['division_id' => $division->id]);
        $entry = $this->entry($this->user('locked-owner', ['fo']), 'self', 'numeric', $division);
        $task = $entry->taskAssignee->task;
        $task->update(['created_by' => $kadiv->id]);
        $entry->update(['value_number' => 0]);
        $this->actingAs($kadiv)->get(route('tasks.edit', $task))->assertOk()
            ->assertSee('Laporan sudah ada isinya')->assertSee('fieldset disabled', false);
        $this->put(route('tasks.update', $task), [
            'title' => 'Forbidden change', 'division_scope' => $division->id, 'tracking_mode' => 'checklist',
        ])->assertSessionHasErrors('task');
        $this->assertSame('numeric', $task->fresh()->tracking_mode);
        $this->assertSame('0.00', $entry->fresh()->value_number);
        $this->put(route('tasks.update', $task), [
            'title' => 'Updated description only', 'division_scope' => $division->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->user('other-kadiv', ['kadiv']))->put(route('tasks.update', $task), [
            'title' => 'Unauthorized', 'division_scope' => $division->id,
        ])->assertForbidden();
    }

    public function test_invalid_checklist_cumulative_conversion_does_not_change_task(): void
    {
        $entry = $this->entry($this->user('cumulative-owner', ['fo']), 'self', 'numeric');
        $task = $entry->taskAssignee->task;
        $task->update(['repeat_mode' => 'cumulative']);
        try {
            app(\App\Services\TaskEditService::class)->update($task, ['tracking_mode' => 'checklist']);
            $this->fail('Checklist must use daily or once mode.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('repeat_mode', $e->errors());
        }
        $this->assertSame('numeric', $task->fresh()->tracking_mode);
        $this->assertTrue($entry->fresh()->exists);
    }

    public function test_create_weight_guidance_follows_month_division_and_recipient_role(): void
    {
        $division = Division::create(['name' => 'Operasional', 'code' => 'operasional']);
        $business = Division::create(['name' => 'Bisnis', 'code' => 'bisnis']);
        $admin = $this->user('guidance-admin', ['superadmin']);
        $fo = $this->user('guidance-fo', ['fo']);
        $am = $this->user('guidance-am', ['manager']);
        foreach ([['role:fo', 'operasional', '2026-11-01', 60], ['role:fo', 'bisnis', '2026-11-01', 50],
            ['role:manager', 'operasional', '2026-11-01', 20], ['role:fo', 'operasional', '2026-12-01', 0]] as [$subject, $key, $month, $percent]) {
            KpiComposition::create(['subject_key' => $subject, 'division' => $key, 'period_month' => $month, 'task_percent' => $percent]);
        }
        $this->actingAs($admin)->get(route('tasks.create'))->assertOk()->assertSee('Pembagian bobot penerima')->assertSee('taskWeightPlan');
        $query = ['period_end' => '2026-11-30', 'division_scope' => $division->id, 'assignee_ids' => [$fo->id, $am->id]];
        $this->getJson(route('tasks.weight-guidance', $query))->assertOk()
            ->assertJsonPath('budgets.0.task_percent', 60)->assertJsonPath('budgets.0.result_percent', 40)
            ->assertJsonPath('budgets.1.task_percent', 20)->assertJsonPath('budgets.1.result_percent', 80);
        $query['division_scope'] = $business->id;
        $this->getJson(route('tasks.weight-guidance', $query))->assertOk()
            ->assertJsonPath('budgets.0.task_percent', 50)->assertJsonPath('budgets.1.status', 'missing');
        $query['division_scope'] = $division->id;
        $query['period_end'] = '2026-12-31';
        $this->getJson(route('tasks.weight-guidance', $query))->assertOk()
            ->assertJsonPath('budgets.0.task_percent', 0)->assertJsonPath('budgets.0.status', 'configured')
            ->assertJsonPath('budgets.1.status', 'legacy');
    }

    public function test_weight_guidance_respects_kadiv_scope_and_personal_compositions(): void
    {
        $division = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $other = Division::create(['name' => 'HR', 'code' => 'hr']);
        $kadiv = $this->user('guidance-kadiv', ['kadiv']);
        $kadiv->update(['division_id' => $division->id]);
        $staff = $this->user('guidance-staff', ['staff']);
        $staff->update(['division_id' => $division->id]);
        $outsider = $this->user('guidance-outsider', ['staff']);
        $outsider->update(['division_id' => $other->id]);
        KpiComposition::create(['subject_key' => 'user:'.$staff->id, 'division' => 'finance', 'period_month' => '2026-11-01', 'task_percent' => 35]);
        $query = ['period_end' => '2026-11-30', 'division_scope' => $division->id, 'assignee_ids' => [$staff->id]];
        $this->actingAs($kadiv)->getJson(route('tasks.weight-guidance', $query))->assertOk()
            ->assertJsonPath('budgets.0.task_percent', 35)->assertJsonPath('budgets.0.result_percent', 65);
        $query['assignee_ids'] = [$outsider->id];
        $this->getJson(route('tasks.weight-guidance', $query))->assertForbidden();
        $query['assignee_ids'] = [$staff->id];
        $query['division_scope'] = $other->id;
        $this->getJson(route('tasks.weight-guidance', $query))->assertForbidden();
    }

    public function test_weight_guidance_totals_are_personal_and_exclude_other_divisions_months_and_inactive_tasks(): void
    {
        $division = Division::create(['name' => 'Operations', 'code' => 'operasional']);
        $other = Division::create(['name' => 'Business', 'code' => 'bisnis']);
        $admin = $this->user('totals-admin', ['superadmin']);
        $first = $this->user('totals-first', ['fo']);
        $second = $this->user('totals-second', ['fo']);
        KpiComposition::create(['subject_key' => 'role:fo', 'division' => 'operasional', 'period_month' => '2026-11-01', 'task_percent' => 60]);
        $entry = $this->entry($first, 'self', 'checklist', $division);
        $entry->taskAssignee->update(['weight_percent' => 30]);
        $this->entry($second, 'self', 'checklist', $division)->taskAssignee->update(['weight_percent' => 60]);
        $this->entry($first, 'self', 'checklist', $other)->taskAssignee->update(['weight_percent' => 50]);
        $old = $this->entry($first, 'self', 'checklist', $division);
        $old->taskAssignee->task->update(['period_end' => '2026-10-31']);
        $inactive = $this->entry($first, 'self', 'checklist', $division);
        $inactive->taskAssignee->task->update(['status' => 'frozen']);
        $finalized = $this->entry($first, 'self', 'checklist', $division);
        $finalized->taskAssignee->update(['finalized_at' => now()]);
        $this->entry($first, 'self', 'checklist', $division)->taskAssignee->update(['weight_percent' => null]);
        $query = ['period_end' => '2026-11-30', 'division_scope' => $division->id, 'assignee_ids' => [$first->id, $second->id]];
        $this->actingAs($admin)->getJson(route('tasks.weight-guidance', $query))->assertOk()
            ->assertJsonCount(2, 'budgets')->assertJsonPath('budgets.0.key', (string) $first->id)
            ->assertJsonPath('budgets.0.existing_weight', 30)->assertJsonPath('budgets.0.target_percent', 60)
            ->assertJsonPath('budgets.0.unweighted_count', 1)->assertJsonPath('budgets.1.existing_weight', 60);
        $query['period_end'] = '2026-12-31';
        $this->getJson(route('tasks.weight-guidance', $query))->assertOk()->assertJsonPath('budgets.0.status', 'legacy')
            ->assertJsonPath('budgets.0.target_percent', 100)->assertJsonPath('budgets.0.existing_weight', 0);
    }

    public function test_task_details_match_composed_divisions_and_keep_pending_distinct_from_zero(): void
    {
        $fo = $this->user('detail-fo', ['fo']);
        $divisions = [];
        foreach (['operasional' => 60, 'bisnis' => 50, 'finance' => 0, 'hr' => 0] as $key => $portion) {
            $divisions[$key] = Division::create(['name' => $key, 'code' => $key]);
            KpiComposition::create(['subject_key' => 'role:fo', 'period_month' => '2026-11-01', 'division' => $key, 'task_percent' => $portion]);
        }
        $numeric = $this->entry($fo, 'self', 'numeric', $divisions['operasional']);
        $numeric->taskAssignee->update(['weight_percent' => 60]);
        $numeric->taskAssignee->task->update(['repeat_mode' => 'cumulative', 'period_start' => '2026-10-15']);
        $numeric->update(['validation_status' => 'approved', 'value_number' => 80]);
        $checklist = $this->entry($fo, 'self', 'checklist', $divisions['bisnis']);
        $checklist->taskAssignee->update(['weight_percent' => 50]);
        $checklist->update(['validation_status' => 'approved', 'value_checklist' => true]);
        $service = app(KpiCompositionService::class);
        $calculate = fn () => $service->forUser($fo, 'fo', Carbon::parse('2026-11-01'), []);
        $out = $calculate();
        $detail = collect($out['task_details']['divisions'])->keyBy('key');
        $this->assertEquals(80, $detail['operasional']['score']);
        $this->assertEquals(48, $detail['operasional']['tasks'][0]['points']);
        $this->assertSame('15/10/2026', $detail['operasional']['tasks'][0]['period_start']);
        $this->assertEquals(50, $detail['bisnis']['tasks'][0]['points']);
        $this->assertEqualsWithDelta((48 + 50) / 110, $out['task'], 1e-12);
        $numeric->update(['validation_status' => 'pending']);
        $waiting = collect($calculate()['task_details']['divisions'])->keyBy('key')['operasional'];
        $this->assertNull($waiting['score']);
        $this->assertNull($waiting['tasks'][0]['progress']);
        $this->assertNull($waiting['tasks'][0]['points']);
        $this->assertSame('Menunggu penilaian', $waiting['tasks'][0]['status']);
        $this->assertStringContainsString('belum masuk progres', $waiting['tasks'][0]['impact_note']);
        $numeric->update(['validation_status' => 'rejected', 'value_number' => 0]);
        $rejected = collect($calculate()['task_details']['divisions'])->keyBy('key')['operasional'];
        $this->assertEquals(0, $rejected['score']);
        $this->assertEquals(0, $rejected['tasks'][0]['points']);
        $this->assertSame('Tidak tercapai', $rejected['tasks'][0]['status']);
        $this->assertSame('Laporan tidak diterima dan tidak menambah progres tugas.', $rejected['tasks'][0]['impact_note']);
        $numeric->taskAssignee->update(['weight_percent' => 70]);
        $over = collect($calculate()['task_details']['divisions'])->keyBy('key')['operasional'];
        $this->assertNull($over['score']);
        $this->assertContains('Total bobot melebihi porsi Tugas divisi.', $over['issues']);
        $numeric->taskAssignee->update(['weight_percent' => null]);
        $unweighted = collect($calculate()['task_details']['divisions'])->keyBy('key')['operasional'];
        $this->assertNull($unweighted['tasks'][0]['points']);
        $this->assertContains('Ada tugas yang belum diberi bobot.', $unweighted['issues']);
        $this->assertContains('Total bobot kurang dari porsi Tugas divisi.', $unweighted['issues']);
    }

    public function test_detail_filters_and_empty_or_missing_divisions_match_task_basket(): void
    {
        $fo = $this->user('detail-scope', ['fo']);
        $division = Division::create(['name' => 'Finance', 'code' => 'finance']);
        KpiComposition::create(['subject_key' => 'role:fo', 'period_month' => '2026-11-01', 'division' => 'finance', 'task_percent' => 20]);
        $blank = $this->entry($fo, 'self', 'numeric', $division);
        $blank->taskAssignee->update(['weight_percent' => 20]);
        foreach (['old', 'finalized', 'inactive'] as $case) {
            $e = $this->entry($fo, 'self', 'numeric', $division);
            $e->taskAssignee->task->update(['title' => 'excluded-'.$case]);
            if ($case === 'old') $e->taskAssignee->task->update(['period_end' => '2026-10-31']);
            if ($case === 'finalized') $e->taskAssignee->update(['finalized_at' => now()]);
            if ($case === 'inactive') $e->taskAssignee->task->update(['status' => 'frozen']);
        }
        $out = app(KpiCompositionService::class)->forUser($fo, 'fo', Carbon::parse('2026-11-01'), []);
        $details = collect($out['task_details']['divisions'])->keyBy('key');
        $this->assertNull($out['task']);
        $this->assertCount(1, $details['finance']['tasks']);
        $this->assertSame('Belum diisi / belum dinilai', $details['finance']['tasks'][0]['status']);
        $this->assertNull($details['finance']['tasks'][0]['progress']);
        $this->assertNull($details['bisnis']['expected_weight']);
        $this->assertSame([], $details['bisnis']['tasks']);
        $this->assertContains('Komposisi divisi belum diatur.', $details['bisnis']['issues']);
        $num = fn ($v) => $v === null ? '-' : (string) $v;
        $html = view('kpi-reconciliation.partials.task-details', ['row' => ['task_details' => $out['task_details']], 'mode' => 'running', 'num' => $num])->render();
        $this->assertStringContainsString('KPI Tugas', $html);
        $this->assertStringContainsString('Belum diisi / belum dinilai', $html);
        $this->assertStringNotContainsString('excluded-', $html);
        $legacy = view('kpi-reconciliation.partials.task-details', ['row' => [], 'mode' => 'final', 'num' => $num])->render();
        $this->assertStringContainsString('Rincian tugas belum tersimpan pada finalisasi ini', $legacy);
    }

    public function test_daily_task_detail_uses_working_days_and_keeps_snapshot_detail_frozen(): void
    {
        Schema::create('period_working_days', function (Blueprint $t) { $t->id(); $t->date('tanggal'); $t->timestamps(); });
        DB::table('period_working_days')->insert([['tanggal' => '2026-11-12'], ['tanggal' => '2026-11-13']]);
        $owner = $this->user('daily-detail', ['fo']);
        $division = Division::create(['name' => 'Finance', 'code' => 'finance']);
        $e = $this->entry($owner, 'supervisor', 'checklist', $division);
        $e->taskAssignee->task->update(['repeat_mode' => 'daily_split', 'period_start' => '2026-11-12']);
        $e->update(['entry_date' => '2026-11-12', 'validation_status' => 'approved', 'value_checklist' => true]);
        $e->taskAssignee->entries()->create(['entry_date' => '2026-11-13', 'validation_status' => 'rejected', 'value_checklist' => false]);
        // SQLite stores Eloquent date casts with a time suffix; MySQL DATE columns do not.
        DB::table('task_entries')->where('id', $e->id)->update(['entry_date' => '2026-11-12']);
        DB::table('task_entries')->where('task_assignee_id', $e->task_assignee_id)->where('validation_status', 'rejected')->update(['entry_date' => '2026-11-13']);
        $assignee = $e->taskAssignee->fresh(['task.division', 'entries']);
        $progress = app(\App\Services\TaskProgressService::class)->currentPercentage($assignee);
        $detail = app(\App\Services\TaskKpiDetailService::class)->division('finance', collect([$assignee]), [$assignee->id => $progress], 10, $progress / 100);
        $this->assertEquals(50, $detail['score']);
        $this->assertEquals(5, $detail['tasks'][0]['points']);
        $this->assertSame('Tercapai sebagian', $detail['tasks'][0]['status']);
        $mapper = app(\App\Services\Scoring\KpiSnapshotMapper::class);
        $row = ['user' => $owner, 'branch' => 'A', 'am' => '-', 'korwil' => '-', 'fo_count' => 0, 'divisions' => [], 'items' => [],
            'total' => ['percent' => 50, 'scored' => true, 'label' => '50%', 'tone' => 'yellow'], 'excluded' => 0, 'coverage' => null,
            'task_details' => ['mode' => 'composed', 'divisions' => [$detail]]];
        $presenter = \Mockery::mock(\App\Services\KpiReportPresenter::class);
        $presenter->shouldReceive('build')->with('fo', \Mockery::any(), null)->once()->andReturn(['rows' => [$row]]);
        foreach (['manager', 'korwil', 'staff', 'kadiv'] as $role) $presenter->shouldReceive('build')->with($role, \Mockery::any(), null)->andReturn(['rows' => []]);
        $snapshots = new \App\Services\KpiSnapshotService2($presenter, $mapper);
        Carbon::setTestNow('2026-12-01 10:00:00');
        $snapshots->finalizeMonth(Carbon::parse('2026-11-01'), $owner->id);
        DB::table('kpi_result_snapshots')->update(['period_month' => '2026-11-01']);
        $e->taskAssignee->task->update(['title' => 'Changed later']);
        $e->update(['value_checklist' => false]);
        $stored = $snapshots->load('fo', Carbon::parse('2026-11-01'))['rows'][0]['task_details'];
        $this->assertEquals(5, $stored['divisions'][0]['tasks'][0]['points']);
        $this->assertSame('Test task', $stored['divisions'][0]['tasks'][0]['title']);
        $admin = $this->user('detail-admin', ['superadmin']);
        $this->actingAs($owner)->get(route('kpi-reconciliation.index', ['role' => 'fo', 'month' => '2026-11']))
            ->assertOk()->assertSee('KPI Tugas')->assertDontSee('Test task')->assertDontSee('Bobot asli')->assertDontSee('Poin dalam divisi')->assertDontSee('Bobot terpasang');
        $this->get(route('kpi-reconciliation.detail', ['user' => $owner->id, 'role' => 'fo', 'month' => '2026-11']))
            ->assertOk()->assertSee('Test task')->assertDontSee('Bobot asli')->assertDontSee('Poin dalam divisi')->assertDontSee('Bobot terpasang');
        $this->actingAs($admin)->get(route('kpi-reconciliation.index', ['role' => 'fo', 'month' => '2026-11']))
            ->assertOk()->assertSee('KPI Tugas')->assertSee('KPI Hasil')->assertDontSee('Test task')->assertDontSee('Bobot asli');
        $this->get(route('kpi-reconciliation.detail', ['user' => $owner->id, 'role' => 'fo', 'month' => '2026-11']))
            ->assertOk()->assertSee('Test task')->assertSee('Bobot asli')->assertSee('Poin dalam divisi')->assertDontSee('Changed later');
        $report = $snapshots->load('fo', Carbon::parse('2026-11-01'));
        $export = (new \App\Exports\KpiReportExport($report))->array();
        unset($report['rows'][0]['task_details']);
        $this->assertSame($export, (new \App\Exports\KpiReportExport($report))->array());
        $record = \App\Models\KpiResultSnapshot::first();
        $payload = $record->payload;
        unset($payload['task_details']);
        $record->update(['payload' => $payload]);
        $this->get(route('kpi-reconciliation.detail', ['user' => $owner->id, 'role' => 'fo', 'month' => '2026-11']))
            ->assertOk()->assertSee('Rincian tugas belum tersimpan pada finalisasi ini')->assertDontSee('Changed later');

    }
}
