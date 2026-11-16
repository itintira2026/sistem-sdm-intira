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
            '2026_09_27_171356_add_task_assignee_id_to_task_status_logs.php',
            '2026_09_28_155446_add_unit_type_to_tasks_table.php',
            '2026_09_29_070902_add_removal_fields_to_task_assignees_table.php',
            '2026_10_08_123418_add_file_size_to_task_attachments_table.php',
            '2026_11_02_142306_create_kpi_result_snapshots_table.php',
            '2026_11_13_000001_add_kpi_compositions_and_task_input_policy.php',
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
        $response->assertDontSee('data-board-section="history"',false)->assertDontSee('Waiting report');
        $this->get(route('tasks.my-kpi',['tab'=>'history']))->assertOk()->assertSee('Menunggu keputusan')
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
        $this->get(route('tasks.my-kpi',['tab'=>'history']))->assertOk()->assertViewHas('history',fn($rows)=>$rows->first()['percentage']===100.0);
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
            ->assertSee('32.000 poin')->assertSee('54.000 poin')->assertDontSee('Isi sekarang')->assertViewHas('taskDetails',$data['taskDetails']);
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
        $this->actingAs($fo)->get(route('tasks.my-kpi'))->assertOk()->assertSee('20.000%')->assertSee('80.00%')->assertSee('8.00 poin')->assertSee('periode lama');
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
        $this->actingAs($admin)->get(route('tasks.create'))->assertOk()->assertSee('Total bobot asli KPI Tugas')->assertSee('loadWeightGuidance');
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
        $numeric->update(['validation_status' => 'rejected', 'value_number' => 0]);
        $rejected = collect($calculate()['task_details']['divisions'])->keyBy('key')['operasional'];
        $this->assertEquals(0, $rejected['score']);
        $this->assertEquals(0, $rejected['tasks'][0]['points']);
        $this->assertSame('Tidak tercapai', $rejected['tasks'][0]['status']);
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
        $this->actingAs($admin)->get(route('kpi-reconciliation.index', ['role' => 'fo', 'month' => '2026-11']))
            ->assertOk()->assertSee('KPI Tugas')->assertSee('KPI Hasil')->assertSee('Test task')->assertDontSee('Changed later');
        $report = $snapshots->load('fo', Carbon::parse('2026-11-01'));
        $export = (new \App\Exports\KpiReportExport($report))->array();
        unset($report['rows'][0]['task_details']);
        $this->assertSame($export, (new \App\Exports\KpiReportExport($report))->array());
        $record = \App\Models\KpiResultSnapshot::first();
        $payload = $record->payload;
        unset($payload['task_details']);
        $record->update(['payload' => $payload]);
        $this->get(route('kpi-reconciliation.index', ['role' => 'fo', 'month' => '2026-11']))
            ->assertOk()->assertSee('Rincian tugas belum tersimpan pada finalisasi ini')->assertDontSee('Changed later');

    }
}
