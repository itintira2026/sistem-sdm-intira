<?php

namespace Tests\Unit;

use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskEntry;
use App\Models\User;
use App\Services\TaskEntryPolicy;
use App\Services\TaskValidationService;
use Carbon\Carbon;
use Mockery;
use Tests\TestCase;

class TaskEntryPolicyTest extends TestCase
{
    private function entry(string $status = 'pending', string $mode = 'self'): TaskEntry
    {
        $task = new Task(['status' => 'active', 'input_by' => $mode, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30']);
        $a = new TaskAssignee(['user_id' => 7]);
        $a->setRelation('task', $task);
        $entry = new TaskEntry(['validation_status' => $status, 'entry_date' => '2026-11-13', 'updated_at' => now()]);
        $entry->setRelation('taskAssignee', $a);

        return $entry;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-13 10:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_same_day_owner_can_correct_only_before_decision(): void
    {
        $policy = new TaskEntryPolicy(new TaskValidationService);
        $u = new User;
        $u->id = 7;
        $this->assertTrue($policy->canFill($u, $this->entry()));
        $this->assertFalse($policy->canFill($u, $this->entry('approved')));
        $this->assertFalse($policy->canFill($u, $this->entry('rejected')));
        $e = $this->entry();
        $e->entry_date = '2026-11-12';
        $this->assertFalse($policy->canFill($u, $e));
    }

    public function test_once_task_cannot_be_corrected_next_day(): void
    {
        $policy = new TaskEntryPolicy(new TaskValidationService);
        $u = new User;
        $u->id = 7;
        $e = $this->entry();
        $e->entry_date = null;
        $e->submitted_at = '2026-11-12 09:00:00';
        $this->assertFalse($policy->canFill($u, $e));
    }

    public function test_supervisor_mode_rejects_owner_and_accepts_evaluator(): void
    {
        $validation = Mockery::mock(TaskValidationService::class);
        $validation->shouldReceive('isEvaluator')->withArgs(fn ($u) => $u->id === 7)->andReturn(false);
        $validation->shouldReceive('isEvaluator')->withArgs(fn ($u) => $u->id === 8)->andReturn(true);
        $policy = new TaskEntryPolicy($validation);
        $owner = new User;
        $owner->id = 7;
        $supervisor = new User;
        $supervisor->id = 8;
        $e = $this->entry('pending', 'supervisor');
        $this->assertFalse($policy->canFill($owner, $e));
        $this->assertTrue($policy->canFill($supervisor, $e));
    }
}
