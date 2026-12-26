<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\User;
use App\Services\PersonalTaskWeightService;
use App\Services\TaskAssignmentPermissionService;
use App\Support\TaskPeople;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class AssignedTasksController extends Controller
{
    private function month(Request $request): Carbon
    {
        $request->validate(['month' => 'nullable|integer|between:1,12', 'year' => 'nullable|integer|between:2000,2100',
            'people_search' => 'nullable|string|max:120', 'people_role' => 'nullable|in:fo,manager,korwil,staff,kadiv',
            'weight_status' => 'nullable|in:complete,incomplete,no_tasks,missing_composition,unweighted',
            'task_search' => 'nullable|string|max:120', 'task_status' => 'nullable|in:active,frozen', 'creator_search' => 'nullable|string|max:120', 'division_scope'=>'nullable|integer|exists:divisions,id']);

        return Carbon::create((int) $request->query('year', now()->year), (int) $request->query('month', now()->month), 1)->startOfDay();
    }

    private function tasks(Carbon $month)
    {
        return Task::where('has_weight', true)->where('period_end', '>=', $month->toDateString())->where('period_end', '<', $month->copy()->addMonth()->toDateString())
            ->with(['division', 'creator'])->withCount('assignees')
            ->withCount(['assignees as unweighted_count' => fn ($q) => $q->whereNull('finalized_at')->whereNull('weight_percent')]);
    }

    public function index(TaskAssignmentPermissionService $permissions, PersonalTaskWeightService $weights, Request $request)
    {
        $startOfMonth = $this->month($request);
        $actor = Auth::user();
        $delegations = app(\App\Services\TaskDelegationService::class);
        $delegatedAccess = $delegations->isDelegate($actor);
        $delegationDivisions = $delegatedAccess ? $delegations->grants($actor,$startOfMonth)->with('division')->get()->unique('division_id') : collect();
        $divisionScope = $delegatedAccess ? (int)$request->input('division_scope', $delegationDivisions->first()?->division_id ?? 0) : null;
        if ($delegatedAccess && $request->filled('division_scope')) abort_unless($delegationDivisions->contains('division_id',$divisionScope),403);
        $taskDelegations = $actor->hasAnyRole(['kadiv','superadmin']) ? \App\Models\TaskDelegation::with(['korwil.roles','grantor.roles','division'])->whereDate('period_month',$startOfMonth->toDateString())->when(!$actor->hasRole('superadmin'),fn($q)=>$q->where('division_id',$actor->division_id))->orderBy('id')->get() : collect();
        $delegationCandidates = $actor->hasRole('kadiv') ? User::where('is_active',true)->role('korwil')->with('roles')->whereHas('managedBranches')->orderBy('name')->get()->filter(fn($p)=>$delegations->isDelegate($p)) : collect();
        $query = $permissions->eligibleAssignees($actor, $startOfMonth, $divisionScope ?: null)->with('division', 'roles')->orderBy('name');
        if ($request->filled('people_search')) {
            \App\Support\TextSearch::apply($query, $request->people_search, ['name']);
        }
        TaskPeople::filterRole($query, $request->query('people_role'));
        if ($request->filled('weight_status')) {
            $candidates = $query->get();
            $totals = $weights->summaries($candidates, $actor, $startOfMonth, $divisionScope);
            $candidates = $candidates->filter(fn ($person) => $totals[$person->id]->status === $request->weight_status)->values();
            $page = max(1, (int) $request->query('people_page', 1));
            $team = new LengthAwarePaginator($candidates->forPage($page, 15)->values(), $candidates->count(), 15, $page, ['path' => $request->url(), 'pageName' => 'people_page', 'query' => $request->except('people_page')]);
            $weightTotals = $totals->only($team->pluck('id'));
        } else {
            $team = $query->paginate(15, ['*'], 'people_page')->withQueryString();
            $weightTotals = $weights->summaries($team->getCollection(), $actor, $startOfMonth, $divisionScope);
        }
        $tasksQuery = $this->tasks($startOfMonth)->where(fn($q)=>$q->where('created_by',$actor->id)->when($actor->hasRole('kadiv'),fn($q)=>$q->orWhere(fn($q)=>$q->whereNotNull('task_delegation_id')->where('division_scope',$actor->division_id))));
        if ($request->filled('task_search')) {
            \App\Support\TextSearch::apply($tasksQuery, $request->task_search, ['title']);
        }
        if ($request->filled('task_status')) {
            $tasksQuery->where('status', $request->task_status);
        }
        $tasks = $tasksQuery->latest('id')->paginate(15, ['*'], 'tasks_page')->withQueryString();
        $creators = null;
        if ($actor->hasRole('superadmin')) {
            $creatorsQuery = User::with('roles', 'division')->where(function ($q) use ($startOfMonth) {
                $q->whereHas('createdTasks', fn ($t) => $t->where('has_weight', true)->where('period_end', '>=', $startOfMonth->toDateString())->where('period_end', '<', $startOfMonth->copy()->addMonth()->toDateString()))
                    ->orWhere(fn ($u) => $u->where('is_active', true)->whereHas('roles', fn ($r) => $r->where('name', 'kadiv')));
            })->withCount(['createdTasks as month_tasks_count' => fn ($t) => $t->where('has_weight', true)->where('period_end', '>=', $startOfMonth->toDateString())->where('period_end', '<', $startOfMonth->copy()->addMonth()->toDateString())]);
            if ($request->filled('creator_search')) {
                \App\Support\TextSearch::apply($creatorsQuery, $request->creator_search, ['name']);
            }
            $creators = $creatorsQuery->orderByDesc('month_tasks_count')->orderBy('name')->paginate(25, ['*'], 'creators_page')->withQueryString();
        }
        $prevMonth = $startOfMonth->copy()->subMonth();
        $nextMonth = $startOfMonth->copy()->addMonth();

        return view('tasks.assigned', compact('delegatedAccess','delegationDivisions','divisionScope','taskDelegations','delegationCandidates','team', 'weightTotals', 'tasks', 'creators', 'startOfMonth', 'prevMonth', 'nextMonth'));
    }

    public function creatorTasks(Request $request, User $creator)
    {
        abort_unless(Auth::user()->hasRole('superadmin'), 403);
        $month = $this->month($request);
        $tasks = $this->tasks($month)->where('created_by',$creator->id)->latest('id')->paginate(15)->withQueryString();

        return view('tasks.partials.creator-tasks',compact('tasks','creator'));
    }
}
