<?php

namespace App\Http\Controllers;

use App\Models\TaskAssignee;
use App\Models\Division;
use App\Models\Task;
use App\Models\User;
use App\Services\KpiSnapshotService;
use App\Services\TeamVisibilityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TeamDrilldownController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request, TeamVisibilityService $visibility, KpiSnapshotService $snapshotService)
    {
        $request->validate([
            'month' => 'nullable|integer|min:1|max:12',
            'year' => 'nullable|integer|min:2000|max:2200',
            'role' => 'nullable|in:all,fo,manager,korwil,staff,kadiv',
            'group' => 'nullable|in:head_office,lapangan',
            'search' => 'nullable|string|max:120',
        ]);

        $viewer = Auth::user();
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);
        $startOfMonth = Carbon::create($year, $month, 1);
        $groupOptions = $this->groupOptions($viewer);
        $group = $request->query('group', array_key_first($groupOptions));
        abort_unless(array_key_exists($group, $groupOptions), 404);
        $role = $request->query('role', 'all');
        $allRoleOptions = $this->roleOptions($viewer);
        $canViewHeadOfficeLeaders = ! $viewer->hasRole('kadiv') || $viewer->hasRole('superadmin') || $viewer->hasAnyRole([
            'owner', 'ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional',
        ]);
        $groupRoles = $group === 'head_office'
            ? ($canViewHeadOfficeLeaders ? ['kadiv', 'staff'] : ['staff'])
            : ['korwil', 'manager', 'fo'];
        $roleOptions = array_intersect_key($allRoleOptions, array_flip($groupRoles));
        $exportRoleOptions = $this->exportRoleOptions($viewer);
        $isOrganizationWideViewer = $viewer->hasRole('superadmin') || $viewer->hasAnyRole([
            'owner', 'ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional',
        ]);
        $staffExportDivisionId = $viewer->hasRole('kadiv') && ! $isOrganizationWideViewer
            ? $viewer->division_id
            : null;
        abort_unless($role === 'all' || array_key_exists($role, $roleOptions), 404);

        $query = $visibility->visibleQuery($viewer);
        $this->constrainGroup($query, $group);
        if ($role !== 'all') {
            $this->constrainRole($query, $role);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(fn ($q) => $q->where('users.name', 'like', "%{$search}%")
                ->orWhere('users.username', 'like', "%{$search}%"));
        }

        $paginator = $query->orderBy('users.name')->paginate(self::PER_PAGE)->withQueryString();
        $people = $paginator->getCollection();
        $people->each(function (User $person) use ($viewer, $visibility) {
            $person->visibility_scope = $visibility->visibilityScope($viewer, $person);
            $person->visibility_group = $person->hasAnyRole(['kadiv', 'staff']) ? 'head_office' : 'lapangan';
        });

        $monthlyKpis = $snapshotService->getOrCalculateMonthlyForUsers($people, $month, $year);
        $rows = $people->map(function (User $person) use ($monthlyKpis) {
            $kpi = $monthlyKpis->get($person->id);

            return [
                'user' => $person,
                'percentage' => (float) ($kpi->total_percentage ?? 0),
            ];
        });

        $exportUserIds = $visibility->visibleQuery($viewer)->select('users.id');
        $exportDivisions = Division::whereIn('id', Task::query()->where('has_weight', true)
            ->whereIn('id', TaskAssignee::query()->select('task_id')->whereIn('user_id', $exportUserIds))
            ->whereNotNull('division_scope')->distinct()->pluck('division_scope'))
            ->orderBy('name')->get(['id', 'name']);

        return view('tasks.team-drilldown', [
            'rows' => $rows,
            'paginator' => $paginator,
            'month' => $month,
            'year' => $year,
            'monthLabel' => $startOfMonth->translatedFormat('F Y'),
            'prevMonth' => $startOfMonth->copy()->subMonth(),
            'nextMonth' => $startOfMonth->copy()->addMonth(),
            'role' => $role,
            'roleOptions' => $roleOptions,
            'group' => $group,
            'groupOptions' => $groupOptions,
            'exportRoleOptions' => $exportRoleOptions,
            'staffExportDivisionId' => $staffExportDivisionId,
            'exportDivisions' => $exportDivisions,
        ]);
    }

    private function groupOptions(User $viewer): array
    {
        if ($viewer->hasRole('superadmin') || $viewer->hasRole('kadiv') || $viewer->hasAnyRole([
            'owner', 'ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional',
        ])) {
            return ['head_office' => 'Head Office', 'lapangan' => 'Lapangan'];
        }

        return ['lapangan' => 'Lapangan'];
    }

    private function constrainGroup($query, string $group): void
    {
        $roles = $group === 'head_office' ? ['kadiv', 'staff'] : ['korwil', 'manager', 'fo'];
        $query->whereHas('roles', fn ($rolesQuery) => $rolesQuery->whereIn('name', $roles));
    }

    private function exportRoleOptions(User $viewer): array
    {
        if ($viewer->hasRole('superadmin') || $viewer->hasAnyRole([
            'owner', 'ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional',
        ])) return ['kadiv' => 'Kadiv', 'staff' => 'Staff', 'fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil'];
        if ($viewer->hasRole('kadiv')) return ['staff' => 'Staff', 'fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil'];
        if ($viewer->hasRole('korwil')) return ['manager' => 'AM', 'fo' => 'FO'];
        if ($viewer->hasRole('manager')) return ['fo' => 'FO'];
        if ($viewer->hasRole('staff')) return [];

        return ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil'];
    }

    private function roleOptions(User $viewer): array
    {
        if ($viewer->hasRole('manager') && ! $viewer->hasRole('korwil')) {
            return ['fo' => 'FO'];
        }
        if ($viewer->hasRole('korwil')) {
            return ['manager' => 'AM', 'fo' => 'FO'];
        }

        return ['kadiv' => 'Kadiv', 'staff' => 'Staff', 'korwil' => 'Korwil', 'manager' => 'AM', 'fo' => 'FO'];
    }

    private function constrainRole($query, string $role): void
    {
        if ($role === 'manager') {
            $query->role('manager')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'korwil'));
        } else {
            $query->role($role);
        }
    }
}
