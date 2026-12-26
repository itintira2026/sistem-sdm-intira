<?php

// Included after the existing fixtures. All models/data are synthetic on SQLite :memory:.
$staff = $person(701, 'Staff Finance Contoh', 'staff');
$staffTask = clone $task;
$staffTask->title = 'Verifikasi Dokumen Contoh';
$staffTask->unit = 'dokumen';
$staffTask->id = 71;
$staffAssignee = (new App\Models\TaskAssignee)->forceFill(['id' => 71, 'task_id' => 71, 'user_id' => 701, 'individual_target' => 10]);
$staffAssignee->setRelation('user', $staff)->setRelation('task', $staffTask)->setRelation('entries', collect());
$staffEntry = (new App\Models\TaskEntry)->forceFill(['id' => 71, 'task_assignee_id' => 71, 'entry_date' => null, 'value_number' => 8, 'validation_status' => 'pending']);
$staffEntry->setRelation('taskAssignee', $staffAssignee)->setRelation('attachments', collect())->setRelation('corrections', collect());
Illuminate\Support\Facades\Auth::setUser($staff);
$write('staff-fill', '<!doctype html><html><head><meta charset="utf-8"></head><body class="kpi-ui"><div class="kpi-standalone" style="max-width:800px;margin:32px auto;padding:30px;border:1px solid #ddd;border-radius:12px"><h1 style="font-size:24px;font-weight:bold;margin-bottom:20px">Isi Tugas: Verifikasi Dokumen Contoh</h1>'.view('components.entry-fill-form', ['entry' => $staffEntry])->render().'</div></body></html>');
$write('staff-daily', view('role-daily.form', ['today' => Carbon\Carbon::parse('2026-11-16'), 'tz' => 'Asia/Jakarta', 'secondsLeft' => 3600, 'report' => null, 'entries' => collect(), 'items' => $dailyItems, 'attendance' => ['done' => 1, 'total' => 1, 'ratio' => 1], 'fileKind' => fn ($f) => 'any'])->render());
$staffEntry->validation_status = 'approved';
$staffAssignee->setRelation('entries', collect([$staffEntry]));
$staffSummary = $personalSummary;
$staffSummary['composition']['divisions'] = ['finance'=>.86];
$write('staff-kpi', view('tasks.my-kpi', $staffSummary + ['showTaskWeights' => true, 'month' => $month->month, 'year' => $month->year, 'startOfMonth' => $month, 'prevMonth' => $month->copy()->subMonth(), 'nextMonth' => $month->copy()->addMonth(), 'monthlyKpi' => null, 'breakdown' => collect([['task' => $staffTask, 'assignee' => $staffAssignee, 'weight' => 24, 'percentage' => 80, 'contribution' => 19.2]]), 'composition' => ['total' => .86, 'task' => .8, 'result' => .9, 'task_weight' => .4, 'result_weight' => .6]])->render());
$admin = $person(801, 'Superadmin Contoh', 'superadmin');
Illuminate\Support\Facades\Auth::setUser($admin);
$write('admin-user', view('management_data.user.create', ['roles' => collect(['fo', 'manager', 'korwil', 'staff', 'kadiv'])->map(fn ($r) => new Spatie\Permission\Models\Role(['name' => $r, 'guard_name' => 'web']))])->render());
$write('admin-calendar', view('period-working-days.index', ['month' => '2026-11', 'startOfMonth' => $month, 'endOfMonth' => $month->copy()->endOfMonth(), 'prevMonth' => '2026-10', 'nextMonth' => '2026-12', 'workingDays' => array_map(fn ($d) => '2026-11-'.$d, range(16, 30))])->render());
$write('admin-composition', view('kpi-compositions.index', ['role' => 'fo', 'roles' => ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil', 'staff' => 'Staff', 'kadiv' => 'Kadiv'], 'person' => null, 'people' => collect(), 'division' => 'finance', 'month' => $month, 'setting' => new App\Models\KpiComposition(['task_percent' => 40])])->render());
$write('admin-correction', view('task-entries.override', ['entry' => $staffEntry])->render());
$reportRow = ['user' => $staff, 'branch' => 'Cabang Contoh', 'divisions' => ['finance' => ['tone' => 'green', 'label' => '86%']], 'composition' => ['task' => .8, 'result' => .9, 'task_weight' => .4, 'result_weight' => .6, 'total' => .86],
    'total' => ['tone' => 'green', 'label' => '86%'], 'excluded' => 0, 'coverage' => null, 'items' => [], 'moves' => [], 'notes' => [], 'task_details' => ['mode' => 'composed', 'divisions' => []]];
$write('admin-finalization', view('kpi-reconciliation.index', ['role' => 'staff', 'roles' => ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil', 'staff' => 'Staff', 'kadiv' => 'Kadiv'], 'month' => Carbon\Carbon::parse('2026-10-01'),
    'branchId' => null, 'branches' => collect([$branch]), 'mode' => 'unfinalized', 'finalizedAt' => null, 'isSuperadmin' => true, 'scoped' => false, 'multiBranch' => [],
    'users' => new Illuminate\Pagination\LengthAwarePaginator([$staff], 1, 20, 1, ['path' => '/kpi-reconciliation']),
    'report' => ['rows' => [$reportRow], 'divisionKeys' => ['finance'], 'stats' => ['users' => 1, 'average' => 86, 'scored' => 1, 'attention' => 0]]])->render());
$write('admin-modules',view('guide-modules.index',['modules' => $cards, 'installed' => true])->render());
