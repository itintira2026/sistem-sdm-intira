<?php

namespace Tests\Unit;

use App\Models\Task;
use App\Models\TaskAssignee;
use App\Services\TaskProgressService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SystemGuideTaskExamplesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Carbon::setTestNow('2026-11-05 12:00:00');
        Schema::create('task_entries', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('task_assignee_id'); $t->date('entry_date')->nullable();
            $t->float('value_number')->nullable(); $t->boolean('value_checklist')->nullable(); $t->string('validation_status');
        });
        Schema::create('period_working_days', function (Blueprint $t) {
            $t->id(); $t->date('tanggal');
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function assignee(string $repeat, string $tracking = 'numeric'): TaskAssignee
    {
        $task = new Task(['repeat_mode' => $repeat, 'tracking_mode' => $tracking, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30']);
        $a = (new TaskAssignee)->forceFill(['id' => 42, 'individual_target' => 10]);
        $a->setRelation('task', $task);
        return $a;
    }

    public function test_once_and_cumulative_have_different_partial_achievement(): void
    {
        $id = DB::table('task_entries')->insertGetId(['task_assignee_id' => 42, 'value_number' => 8, 'validation_status' => 'approved']);
        $progress = new TaskProgressService;
        $this->assertSame(0.0, $progress->currentPercentage($this->assignee('once')));
        $this->assertSame(80.0, $progress->currentPercentage($this->assignee('cumulative')));
        foreach ([10, 12] as $value) {
            DB::table('task_entries')->where('id', $id)->update(['value_number' => $value]);
            $this->assertSame(100.0, $progress->currentPercentage($this->assignee('once')));
            $this->assertSame(100.0, $progress->currentPercentage($this->assignee('cumulative')));
        }
        DB::table('task_entries')->where('id', $id)->update(['validation_status' => 'pending']);
        $this->assertSame(0.0, $progress->currentPercentage($this->assignee('cumulative')));
    }

    public function test_daily_examples_include_missing_days_and_exclude_holidays_and_future_days(): void
    {
        foreach (range(1, 6) as $day) {
            DB::table('period_working_days')->insert(['tanggal' => '2026-11-0'.$day]);
            if ($day <= 4) DB::table('task_entries')->insert(['task_assignee_id' => 42, 'entry_date' => '2026-11-0'.$day, 'value_number' => 10, 'value_checklist' => true, 'validation_status' => 'approved']);
        }
        $progress = new TaskProgressService;
        $this->assertSame(80.0, $progress->currentPercentage($this->assignee('daily_split')));
        DB::table('task_entries')->where('entry_date', '2026-11-04')->update(['validation_status' => 'rejected', 'value_checklist' => false]);
        $this->assertSame(60.0, $progress->currentPercentage($this->assignee('daily_split', 'checklist')));
        DB::table('task_entries')->where('entry_date', '2026-11-04')->update(['validation_status' => 'approved', 'value_checklist' => true]);
        DB::table('period_working_days')->where('tanggal', '2026-11-05')->delete();
        $this->assertSame(100.0, $progress->currentPercentage($this->assignee('daily_split')));
    }

    public function test_proportional_daily_scores_are_capped_per_day_and_only_accepted_values_count(): void
    {
        $progress = new TaskProgressService;
        foreach (range(1,6) as $day) DB::table('period_working_days')->insert(['tanggal'=>'2026-11-0'.$day]);
        foreach ([1=>[8,'approved'],2=>[12,'approved'],3=>[7,'pending'],4=>[10,'rejected'],6=>[10,'approved']] as $day=>[$value,$status]) {
            DB::table('task_entries')->insert(['task_assignee_id'=>42,'entry_date'=>'2026-11-0'.$day,'value_number'=>$value,'validation_status'=>$status]);
        }
        $assignee=$this->assignee('daily_split');$assignee->task->numeric_scoring='proportional';
        $this->assertSame(36.0,$progress->currentPercentage($assignee)); // (80+100+0+0+0)/5; day 6 is future.
        DB::table('period_working_days')->where('tanggal','2026-11-05')->delete();
        $this->assertSame(45.0,$progress->currentPercentage($assignee));
        $assignee->finalized_at=now();$assignee->final_percentage=17.25;
        $this->assertSame(17.25,$progress->currentPercentage($assignee));
    }

    public function test_proportional_once_and_legacy_threshold_coexist(): void
    {
        $id=DB::table('task_entries')->insertGetId(['task_assignee_id'=>42,'value_number'=>8,'validation_status'=>'approved']);
        $progress=new TaskProgressService;
        $proportional=$this->assignee('once');$proportional->task->numeric_scoring='proportional';
        $this->assertSame(80.0,$progress->currentPercentage($proportional));
        $this->assertSame(0.0,$progress->currentPercentage($this->assignee('once')));
        foreach ([0=>0.0,10=>100.0,12=>100.0] as $value=>$expected) {
            DB::table('task_entries')->where('id',$id)->update(['value_number'=>$value]);
            $this->assertSame($expected,$progress->currentPercentage($proportional));
        }
        DB::table('task_entries')->where('id',$id)->update(['validation_status'=>'pending']);
        $this->assertSame(0.0,$progress->currentPercentage($proportional));
        $proportional->individual_target=0;
        $this->assertSame(0.0,$progress->currentPercentage($proportional));
    }
}
