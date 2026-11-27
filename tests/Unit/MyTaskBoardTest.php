<?php

namespace Tests\Unit;

use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskEntry;
use App\Services\TaskProgressService;
use App\Support\MyTaskBoard;
use Tests\TestCase;

class MyTaskBoardTest extends TestCase
{
    private function assignment(string $mode, string $start, string $end, array $rows = [], array $extra = []): TaskAssignee
    {
        $task = new Task(['repeat_mode' => $mode, 'period_start' => $start, 'period_end' => $end, 'status' => 'active', 'input_by' => 'self']);
        $a = new TaskAssignee($extra);
        $a->setRelation('task', $task)->setRelation('entries', collect(array_map(fn ($r) => new TaskEntry($r), $rows)));

        return $a;
    }

    private function board(array $assignments, array $dates = [], string $month = '2026-11'): array
    {
        $progress = \Mockery::mock(TaskProgressService::class);
        $progress->shouldReceive('currentPercentage')->andReturn(33.3);
        $progress->shouldReceive('entryPercentage')->andReturn(100.0);

        return (new MyTaskBoard)->build(collect($assignments), collect($dates), '2026-11-15', $month, $progress);
    }

    public function test_live_daily_history_groups_decisions_missed_days_and_today_separately(): void
    {
        $a = $this->assignment('daily_split', '2026-11-10', '2026-11-30', [
            ['entry_date' => '2026-11-10', 'value_number' => 0, 'validation_status' => 'approved'],
            ['entry_date' => '2026-11-11', 'value_number' => 0, 'validation_status' => 'rejected', 'rejected_reason' => 'Contoh'],
            ['entry_date' => '2026-11-12', 'value_checklist' => false, 'validation_status' => 'pending'],
            ['entry_date' => '2026-11-15', 'validation_status' => 'pending'],
        ]);
        $dates = ['2026-11-10', '2026-11-11', '2026-11-12', '2026-11-14', '2026-11-15', '2026-11-16'];
        $b = $this->board([$a], $dates);
        $this->assertCount(1, $b['active']);
        $this->assertCount(0, $b['upcoming']);
        $this->assertCount(1, $b['history']);
        $card = $b['history']->first();
        $this->assertEquals(['Terlewat' => 1, 'Menunggu keputusan' => 1, 'Tidak diterima' => 1, 'Diterima' => 1], $card['counts']->all());
        $this->assertSame(33.3, $card['percentage']);
        $a->entries->last()->value_checklist = false;
        $b = $this->board([$a], $dates);
        $this->assertCount(0, $b['active']);
        $this->assertSame(2, $b['history']->first()['counts']['Menunggu keputusan']);
    }

    public function test_daily_upcoming_uses_first_workday_and_never_marks_today_or_future_missed(): void
    {
        $a = $this->assignment('daily_split', '2026-11-14', '2026-11-30');
        $b = $this->board([$a], ['2026-11-16', '2026-11-17']);
        $this->assertSame('2026-11-16', $b['upcoming']->first()['schedule']);
        $this->assertEmpty($b['active']);
        $this->assertEmpty($b['history']);
        $b = $this->board([$a], ['2026-11-15', '2026-11-16']);
        $this->assertCount(1, $b['active']);
        $this->assertEmpty($b['history']);
    }

    public function test_once_submitted_false_and_legacy_checked_are_history_before_end_of_period(): void
    {
        $false = $this->assignment('once', '2026-11-01', '2026-11-30', [['value_checklist' => false, 'validation_status' => 'pending']]);
        $checked = $this->assignment('cumulative', '2026-11-01', '2026-11-30', [['validation_status' => 'checked']]);
        $b = $this->board([$false, $checked]);
        $this->assertEmpty($b['active']);
        $this->assertCount(2, $b['history']);
        $this->assertSame('2026-11-01 / 2026-11-30', $b['history']->first()['rows']->first()['date']);
        $this->assertSame('Menunggu keputusan', $b['history']->last()['rows']->first()['status']);
    }

    public function test_expired_once_missed_frozen_assignments_and_month_filter(): void
    {
        $missed = $this->assignment('once', '2026-11-14', '2026-11-14');
        $today = $this->assignment('once', '2026-11-15', '2026-11-15', [['validation_status' => 'pending']]);
        $future = $this->assignment('once', '2026-12-20', '2026-12-20');
        $frozen = $this->assignment('daily_split', '2026-11-10', '2026-11-30', [], ['finalized_at' => '2026-11-12 10:00', 'removed_reason' => 'Mutasi']);
        $b = $this->board([$missed, $today, $future, $frozen], ['2026-11-10', '2026-11-13', '2026-11-15']);
        $this->assertCount(1, $b['active']);
        $this->assertCount(1, $b['upcoming']);
        $this->assertCount(2, $b['history']);
        $this->assertSame('Terlewat', $b['history']->first()['rows']->first()['status']);
        $f = $b['history']->first(fn ($c) => $c['locked']);
        $this->assertCount(1, $f['rows']);
        $this->assertSame('2026-11-10', $f['rows']->first()['date']);
        $b = $this->board([$missed, $today, $future, $frozen], [], '2026-10');
        $this->assertEmpty($b['history']);
        $this->assertCount(1, $b['upcoming']);
    }

    public function test_unreported_period_history_sorts_by_end_date(): void
    {
        $range = $this->assignment('cumulative', '2026-11-01', '2026-11-14');
        $once = $this->assignment('once', '2026-11-10', '2026-11-10');
        $this->assertSame($range, $this->board([$once, $range])['history']->first()['assignee']);
    }

    public function test_empty_calendar_is_visible_and_legacy_cross_month_stays_in_end_month(): void
    {
        $a = $this->assignment('daily_split', '2026-11-01', '2026-11-30');
        $b = $this->board([$a]);
        $this->assertTrue($b['active']->first()['calendarMissing']);
        $expired = $this->assignment('daily_split', '2026-11-01', '2026-11-14');
        $this->assertTrue($this->board([$expired])['history']->first()['calendarMissing']);
        $legacy = $this->assignment('once', '2026-10-20', '2026-11-20', [['value_number' => 8, 'validation_status' => 'approved']]);
        $this->assertCount(1, $this->board([$legacy])['history']);
        $this->assertEmpty($this->board([$legacy],[],'2026-10')['history']);
        $this->assertSame('2026-10-20',$legacy->task->period_start->toDateString());
    }

    public function test_accepted_history_rows_explain_proportional_threshold_and_checklist_results(): void
    {
        $assignments = collect([
            ['Proporsional', 'numeric', 'proportional', 'once', 90, 100, null],
            ['Ambang', 'numeric', 'threshold', 'once', 90, 100, null],
            ['Checklist', 'checklist', 'threshold', 'once', null, null, false],
        ])->map(function ($fixture) {
            [$title, $tracking, $numericScoring, $repeatMode, $value, $target, $checklist] = $fixture;
            $task = new Task([
                'title' => $title, 'tracking_mode' => $tracking, 'numeric_scoring' => $numericScoring,
                'repeat_mode' => $repeatMode, 'period_start' => '2026-11-01', 'period_end' => '2026-11-14',
                'status' => 'active', 'unit_type' => 'number',
            ]);
            $assignee = new TaskAssignee(['individual_target' => $target]);
            $entry = new TaskEntry([
                'value_number' => $value, 'value_checklist' => $checklist, 'validation_status' => 'approved',
                'submitted_at' => '2026-11-14 10:00:00',
            ]);
            $entry->setRelation('corrections', collect());
            $assignee->setRelation('task', $task)->setRelation('entries', collect([$entry]));

            return $assignee;
        });

        $board = (new MyTaskBoard)->build($assignments, collect(), '2026-11-15', '2026-11', app(TaskProgressService::class));
        $calculations = $board['history']->mapWithKeys(fn ($row) => [$row['task']->title => $row['rows']->first()['calculation']]);

        $this->assertSame(90.0, $calculations['Proporsional']['percentage']);
        $this->assertSame('90', $calculations['Proporsional']['value']);
        $this->assertSame(0.0, $calculations['Ambang']['percentage']);
        $this->assertSame('Target belum tercapai', $calculations['Ambang']['zero_message']);
        $this->assertSame(0.0, $calculations['Checklist']['percentage']);
        $this->assertSame('Tidak selesai', $calculations['Checklist']['value']);
        $this->assertSame('Checklist belum selesai', $calculations['Checklist']['zero_message']);
    }
}
