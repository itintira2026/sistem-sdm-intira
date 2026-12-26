<?php

namespace App\Http\Controllers;

use App\Models\PeriodWorkingDay;
use App\Models\TaskAssignee;
use App\Services\TaskProgressService;
use App\Support\MyTaskBoard;
use Carbon\Carbon;
use Illuminate\Http\Request;

class MyTasksController extends Controller
{
    public function index(Request $request, TaskProgressService $progressService, MyTaskBoard $presenter)
    {
        $request->validate(['month' => 'sometimes|integer|between:1,12', 'year' => 'sometimes|integer|between:1900,9999', 'selesai_page' => 'sometimes|integer|min:1',
            'task_search' => 'sometimes|nullable|string|max:120', 'task_division' => 'sometimes|nullable|integer',
            'today_status' => 'sometimes|in:all,pending,approved,corrected,rejected', 'today_page' => 'sometimes|integer|min:1']);
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);
        $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();
        $today = now()->toDateString();
        $assignmentQuery = TaskAssignee::with(['task.division', 'entries.attachments'])
            ->where('user_id', $request->user()->id)
            ->whereHas('task', function ($q) use ($today, $request) {
                $q->where('has_weight', true)->whereDate('period_end', '>=', $today);
                if ($request->filled('task_search')) $q->where('title', 'like', '%'.addcslashes($request->string('task_search')->toString(), '%_').'%');
                if ($request->filled('task_division')) $q->where('division_scope', $request->integer('task_division'));
            });
        $assignments = $assignmentQuery->get();
        $divisionOptions = TaskAssignee::query()->where('user_id', $request->user()->id)->whereHas('task', fn ($q) => $q->where('has_weight', true)->whereDate('period_end', '>=', $today))
            ->with('task.division')->get()->pluck('task.division')->filter()->unique('id')->sortBy('name')->values();
        $daily = $assignments->filter(fn ($a) => $a->task->repeat_mode === 'daily_split');
        $workingDates = $daily->isEmpty() ? collect() : PeriodWorkingDay::whereBetween('tanggal', [
            $daily->min(fn ($a) => $a->task->period_start->toDateString()),
            $daily->max(fn ($a) => $a->task->period_end->toDateString()),
        ])->get()->map(fn ($d) => $d->tanggal->toDateString());
        $board = $presenter->build($assignments, $workingDates, $today, $startOfMonth->format('Y-m'), $progressService);
        $selfRecordAssignees = TaskAssignee::with(['task', 'entries'])
            ->where('user_id', $request->user()->id)->whereHas('task', fn ($q) => $q->where('has_weight', false))
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])->latest('id')->paginate(5, ['*'], 'self_record_page')->withQueryString();

        return view('tasks.my-tasks', array_merge(app(\App\Services\MyTaskTodayService::class)->forOwner($request->user(), $request), [
            'activeAssignees' => $board['active'], 'upcomingAssignees' => $board['upcoming'],
            'selfRecordAssignees' => $selfRecordAssignees,
            'taskDivisionOptions' => $divisionOptions,
            'month' => $month, 'year' => $year, 'startOfMonth' => $startOfMonth,
            'prevMonth' => $startOfMonth->copy()->subMonth(), 'nextMonth' => $startOfMonth->copy()->addMonth(),
        ]));
    }
}
