<?php

namespace App\Http\Controllers;

use App\Models\PeriodWorkingDay;
use App\Models\TaskAssignee;
use App\Services\TaskProgressService;
use App\Support\MyTaskBoard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class MyTasksController extends Controller
{
    public function index(Request $request, TaskProgressService $progressService, MyTaskBoard $presenter)
    {
        $request->validate(['month' => 'sometimes|integer|between:1,12', 'year' => 'sometimes|integer|between:1900,9999', 'selesai_page' => 'sometimes|integer|min:1']);
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);
        $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();
        $today = now()->toDateString();
        $assignments = TaskAssignee::with(['task.division', 'entries.attachments'])
            ->where('user_id', $request->user()->id)
            ->whereHas('task', fn ($q) => $q->where('has_weight', true)->where(function ($q) use ($today, $startOfMonth, $endOfMonth) {
                $q->whereDate('period_end', '>=', $today)->orWhereBetween('period_end', [$startOfMonth, $endOfMonth]);
            }))->get();
        $daily = $assignments->filter(fn ($a) => $a->task->repeat_mode === 'daily_split');
        $workingDates = $daily->isEmpty() ? collect() : PeriodWorkingDay::whereBetween('tanggal', [
            $daily->min(fn ($a) => $a->task->period_start->toDateString()),
            $daily->max(fn ($a) => $a->task->period_end->toDateString()),
        ])->get()->map(fn ($d) => $d->tanggal->toDateString());
        $board = $presenter->build($assignments, $workingDates, $today, $startOfMonth->format('Y-m'), $progressService);
        $page = (int) $request->query('selesai_page', 1);
        $history = new LengthAwarePaginator($board['history']->forPage($page, 8)->values(), $board['history']->count(), 8, $page, [
            'path' => $request->url(), 'query' => $request->except('selesai_page'), 'pageName' => 'selesai_page',
        ]);
        $selfRecordAssignees = TaskAssignee::with(['task', 'entries'])
            ->where('user_id', $request->user()->id)->whereHas('task', fn ($q) => $q->where('has_weight', false))
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])->latest('id')->paginate(5, ['*'], 'self_record_page')->withQueryString();

        return view('tasks.my-tasks', [
            'activeAssignees' => $board['active'], 'upcomingAssignees' => $board['upcoming'],
            'history' => $history, 'selfRecordAssignees' => $selfRecordAssignees,
            'month' => $month, 'year' => $year, 'startOfMonth' => $startOfMonth,
            'prevMonth' => $startOfMonth->copy()->subMonth(), 'nextMonth' => $startOfMonth->copy()->addMonth(),
        ]);
    }
}
