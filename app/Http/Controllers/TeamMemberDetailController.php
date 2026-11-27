<?php

namespace App\Http\Controllers;

use App\Models\TaskAssignee;
use App\Models\User;
use App\Services\KpiCompositionService;
use App\Services\KpiResultService;
use App\Services\KpiSnapshotService;
use App\Services\KpiSnapshotService2;
use App\Services\TaskWeightVisibilityService;
use App\Services\TeamVisibilityService;
use App\Support\MyTaskHistory;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

/** Read-only detail view of an employee's KPI for an authorized supervisor. */
class TeamMemberDetailController extends Controller
{
    public function index(Request $request, User $user, TeamVisibilityService $visibility, KpiSnapshotService $snapshotService)
    {
        $viewer = Auth::user();
        abort_unless($visibility->canView($viewer, $user), 403, 'Anda tidak berwenang melihat KPI orang ini.');

        $request->validate([
            'month' => 'sometimes|integer|between:1,12',
            'year' => 'sometimes|integer|between:1900,9999',
            'tab' => 'sometimes|in:summary,history,additional',
            'status' => 'sometimes|in:all,pending,approved,rejected,missed',
            'search' => 'nullable|string|max:120',
            'assignee' => 'nullable|integer|min:1',
            'division_id' => 'nullable|integer|min:1',
            'history_page' => 'sometimes|integer|min:1',
            'additional_page' => 'sometimes|integer|min:1',
        ]);

        $tab = $request->query('tab', 'summary');
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);
        $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();
        $selectedAssignee = $request->filled('assignee') ? (int) $request->query('assignee') : null;
        $selectedDivision = $request->filled('division_id') ? (int) $request->query('division_id') : null;

        if ($selectedAssignee) {
            abort_unless(TaskAssignee::where('user_id', $user->id)->whereKey($selectedAssignee)
                ->whereHas('task', fn ($q) => $q->where('has_weight', true)
                    ->whereDate('period_end', '>=', $startOfMonth->toDateString())
                    ->whereDate('period_end', '<=', $endOfMonth->toDateString()))->exists(), 404);
        }

        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', 'all');
        $historyService = app(MyTaskHistory::class);
        $historyRows = $tab === 'history' ? $historyService->forUser($user, $startOfMonth) : collect();
        $historyDivisions = $historyRows->map(fn ($row) => $row['task']->division)
            ->filter()->unique('id')->sortBy('name')->values();
        $historyRows = $historyService->filter($historyRows, $search, $status, $selectedAssignee, $selectedDivision);
        $historyPage = (int) $request->query('history_page', 1);
        $history = new LengthAwarePaginator($historyRows->forPage($historyPage, 8)->values(), $historyRows->count(), 8, $historyPage, [
            'path' => $request->url(), 'query' => $request->except('history_page'), 'pageName' => 'history_page',
        ]);

        $additionalTasks = $tab === 'additional'
            ? TaskAssignee::with(['task', 'entries'])
                ->where('user_id', $user->id)
                ->whereHas('task', fn ($q) => $q->where('has_weight', false))
                ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                ->latest('created_at')->paginate(5, ['*'], 'additional_page')->withQueryString()
            : new LengthAwarePaginator(collect(), 0, 5, 1, ['path' => $request->url(), 'pageName' => 'additional_page']);

        $monthlyKpi = null;
        $breakdown = collect();
        $compositionService = app(KpiCompositionService::class);
        $role = $compositionService->role($user);
        $composition = null;
        $final = $tab === 'summary' && $role ? app(KpiSnapshotService2::class)->load($role, $startOfMonth, null, [$user->id]) : null;
        $isFinal = $final !== null;
        $finalRow = $isFinal ? collect($final['rows'])->first(fn ($row) => $row['user']->id === $user->id) : null;
        $taskDetails = null;

        if ($tab === 'summary') {
            if ($isFinal) {
                $composition = $finalRow['composition'] ?? null;
                $taskDetails = $finalRow['task_details'] ?? $composition['task_details'] ?? null;
            } elseif ($role && $compositionService->settings($compositionService->subject($role, $user), $startOfMonth)->isNotEmpty()) {
                $result = app(KpiResultService::class)->forRole($role, $startOfMonth, [$user->id]);
                $composition = $result['rows'][$user->id]['composition'] ?? null;
                $taskDetails = $composition['task_details'] ?? null;
            } else {
                $monthlyKpi = $snapshotService->getOrCalculateMonthly($user, $month, $year);
                $assignees = TaskAssignee::with(['task', 'entries.attachments'])
                    ->where('user_id', $user->id)
                    ->whereHas('task', fn ($q) => $q->where('has_weight', true)
                        ->whereDate('period_end', '>=', $startOfMonth->toDateString())
                        ->whereDate('period_end', '<=', $endOfMonth->toDateString()))->get();
                $breakdown = $assignees->map(function ($assignee) use ($snapshotService) {
                    $percentage = $snapshotService->getOrCalculateAssignee($assignee);
                    $weight = (float) ($assignee->weight_percent ?? 0);

                    return [
                        'assignee' => $assignee,
                        'task' => $assignee->task,
                        'weight' => $weight,
                        'percentage' => $percentage,
                        'contribution' => round($percentage * $weight / 100, 2),
                    ];
                });
            }
        }

        return view('tasks.team-member-detail', [
            'targetUser' => $user->loadMissing('roles', 'division'),
            'tab' => $tab,
            'history' => $history,
            'search' => $search,
            'status' => $status,
            'selectedAssignee' => $selectedAssignee,
            'selectedDivision' => $selectedDivision,
            'historyDivisions' => $historyDivisions,
            'additionalTasks' => $additionalTasks,
            'showTaskWeights' => app(TaskWeightVisibilityService::class)->canView($viewer),
            'isFinal' => $isFinal,
            'finalRow' => $finalRow,
            'composition' => $composition,
            'taskDetails' => $taskDetails,
            'monthlyKpi' => $monthlyKpi,
            'breakdown' => $breakdown,
            'startOfMonth' => $startOfMonth,
            'month' => $month,
            'year' => $year,
            'monthLabel' => $startOfMonth->translatedFormat('F Y'),
            'prevMonth' => $startOfMonth->copy()->subMonth(),
            'nextMonth' => $startOfMonth->copy()->addMonth(),
        ]);
    }
}
