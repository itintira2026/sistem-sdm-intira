<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Services\PersonalTaskWeightService;
use App\Services\TaskAssignmentPermissionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AssignedTasksController extends Controller
{
    public function index(TaskAssignmentPermissionService $permissions, PersonalTaskWeightService $weights, Request $request)
    {
        $request->validate(['month' => 'nullable|integer|between:1,12', 'year' => 'nullable|integer|between:2000,2100']);
        $actor = Auth::user();
        $startOfMonth = Carbon::create((int) $request->query('year', now()->year), (int) $request->query('month', now()->month), 1)->startOfDay();
        $team = $permissions->eligibleAssignees($actor)->with('division', 'roles')->orderBy('name')->get();
        $weightTotals = $team->mapWithKeys(function ($member) use ($weights, $actor, $startOfMonth) {
            $assignments = $weights->assignments($member, $actor, $startOfMonth);
            $budgets = $weights->budgets($member, $actor, $startOfMonth, $assignments);
            $expected = collect($budgets)->contains(fn ($b) => $b['expected'] === null) ? null : array_sum(array_column($budgets, 'expected'));

            return [$member->id => (object) ['total' => (float) $assignments->sum('weight_percent'), 'jumlah' => $assignments->count(),
                'belum_diatur' => $assignments->whereNull('weight_percent')->count(), 'expected' => $expected]];
        });
        $tasks = Task::where('created_by', $actor->id)->where('has_weight', true)->withCount('assignees')
            ->withCount(['assignees as unweighted_count' => fn ($q) => $q->whereNull('weight_percent')])
            ->whereDate('period_end', '>=', $startOfMonth->toDateString())->whereDate('period_end', '<=', $startOfMonth->copy()->endOfMonth()->toDateString())
            ->with(['assignees' => fn ($q) => $q->whereNull('weight_percent')->with('user')])->latest()->paginate(15)->withQueryString();
        $prevMonth = $startOfMonth->copy()->subMonth();
        $nextMonth = $startOfMonth->copy()->addMonth();

        return view('tasks.assigned', compact('team','weightTotals','tasks','startOfMonth','prevMonth','nextMonth'));
    }
}
