<?php

namespace Tests\Unit;

use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskEntry;
use App\Support\TaskEntryPresentation;
use Carbon\Carbon;
use Tests\TestCase;

class TaskEntryPresentationTest extends TestCase
{
    public function test_pending_submitted_reports_are_never_mislabelled_as_missed(): void
    {
        Carbon::setTestNow('2026-11-19 10:00:00');
        try {
            $task = new Task(['period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'input_by' => 'self']);
            $assignee = (new TaskAssignee)->setRelation('task', $task);
            foreach ([
                ['2026-11-18', 'pending', 80, 'Menunggu keputusan', 'warning'],
                ['2026-11-18', 'pending', 0, 'Menunggu keputusan', 'warning'],
                ['2026-11-18', 'pending', null, 'Terlewat', 'danger'],
                ['2026-11-19', 'pending', null, 'Belum diisi', 'neutral'],
                ['2026-11-20', 'pending', null, 'Belum jadwal', 'neutral'],
                ['2026-11-18', 'approved', 80, 'Diterima', 'success'],
                ['2026-11-18', 'rejected', 80, 'Tidak diterima', 'danger'],
            ] as [$date,$status,$value,$label,$tone]) {
                $entry = (new TaskEntry(['entry_date' => $date, 'validation_status' => $status, 'value_number' => $value]))->setRelation('taskAssignee', $assignee);
                $this->assertSame([$label, $tone], TaskEntryPresentation::status($entry));
            }
        } finally {
            Carbon::setTestNow();
        }
    }
}
