<?php

namespace App\Http\Controllers;

use App\Services\KpiVisibilityService;
use App\Exports\KpiReportExport;
use App\Models\Branch;
use App\Models\User;
use App\Services\KpiOrgService;
use App\Services\KpiReportPresenter;
use App\Services\KpiSnapshotService2;
use App\Services\ReportTemplateService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;


class KpiReconciliationController extends Controller
{
    // private const ROLES = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil'];
    private const ROLES = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil', 'kadiv' => 'Kadiv', 'staff' => 'Staff'];

    public function __construct(
        private ReportTemplateService $templates,
        private KpiReportPresenter $presenter,
        private KpiSnapshotService2 $snapshots,
        private KpiVisibilityService $visibility,
        private KpiOrgService $org,
    ) {}

    public function index(Request $request)
    {
        [$role, $month, $branchId] = $this->context($request);
        $users = $this->candidateUsers($role, $branchId, (string) $request->query('search', ''))
            ->paginate(25)->withQueryString();
        $report = $this->resolveReport($role, $month, $branchId, $users->getCollection()->pluck('id')->all());
        $rowsByUser = collect($report['rows'])->keyBy(fn ($row) => $row['user']->id);
        $report['rows'] = $users->getCollection()->map(fn ($person) => $rowsByUser->get($person->id))
            ->filter()->values()->all();


        return view('kpi-reconciliation.index', [
            'roles'        => self::ROLES,
            'role'         => $role,
            'month'        => $month,
            'branchId'     => $branchId,
            'scoped' => ($this->isKadivScoped(Auth::user()) && in_array($role, ['kadiv', 'staff'], true))
                || $this->visibility->visibleUserIds(Auth::user(), $role) !== null,
            'showTaskWeights' => app(\App\Services\TaskWeightVisibilityService::class)->canView(Auth::user()),
            'branches'     => Branch::orderBy('name')->get(),
            'report'       => $report,
            'users'        => $users,
            'mode'         => $report['mode'],
            'finalizedAt'  => $report['finalized_at'],
            'isSuperadmin' => Auth::user()->hasRole('superadmin'),
            'divisionNames' => \App\Models\Division::pluck('name', 'code')->all(),
            'multiBranch' => (Auth::user()->hasRole('superadmin') && $report['mode'] === 'unfinalized')
                ? $this->org->foWithMultipleBranches()
                : [],
        ]);
    }

    public function export(Request $request)
    {
        [$role, $month, $branchId] = $this->context($request);

        $ids = $this->candidateUsers($role, $branchId, (string) $request->query('search', ''))->pluck('users.id')->all();
        $report = $this->resolveReport($role, $month, $branchId, $ids);

        if (empty($report['rows'])) {
            return back()->with('error', 'Tidak ada data untuk diexport. Pastikan template bulan ini sudah aktif.');
        }

        return Excel::download(
            new KpiReportExport($report),
            "rekonsiliasi_kpi_{$role}_{$month->format('Y-m')}.xlsx"
        );
    }

    public function stats(Request $request)
    {
        [$role, $month, $branchId] = $this->context($request);
        $ids = $this->candidateUsers($role, $branchId, (string) $request->query('search', ''))->pluck('users.id')->all();
        $report = $this->resolveReport($role, $month, $branchId, $ids);

        return response()->json($report['stats']);
    }

    public function detail(Request $request, User $user)
    {
        [$role, $month, $branchId] = $this->context($request);
        $candidate = $this->candidateUsers($role, $branchId, '')->where('users.id', $user->id)->exists();
        abort_unless($candidate, 404);

        $report = $this->resolveReport($role, $month, $branchId, [$user->id]);
        $row = $report['rows'][0] ?? null;
        abort_unless($row, 404);

        return view('kpi-reconciliation.partials.row-detail', [
            'row' => $row,
            'tones' => ['green' => 'text-green-700 bg-green-100', 'yellow' => 'text-yellow-700 bg-yellow-100', 'red' => 'text-red-700 bg-red-100', 'gray' => 'text-gray-500 bg-gray-100'],
            'divisionLabels' => \App\Models\Division::pluck('name', 'code')->all() + config('daily_report_fo.score_divisions', []),
            'showTaskWeights' => app(\App\Services\TaskWeightVisibilityService::class)->canView(Auth::user()),
            'mode' => $report['mode'],
            'num' => fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ','),
        ]);
    }

    public function finalize(Request $request)
    {
        abort_unless(Auth::user()->hasRole('superadmin'), 403, 'Hanya superadmin yang dapat memfinalkan bulan.');

        [$role, $month] = $this->context($request);

        try {
            $done = $this->snapshots->finalizeMonth($month, Auth::id());
        } catch (\DomainException $e) {
            return $this->back($role, $month)->with('error', $e->getMessage());
        }

        $parts = [];

        foreach ($done as $r => $count) {
            $parts[] = self::ROLES[$r] . ': ' . ($count === null ? 'sudah final' : "{$count} baris");
        }

        return $this->back($role, $month)
            ->with('success', 'Bulan ' . $month->format('Y-m') . ' difinalkan. ' . implode(', ', $parts) . '.');
    }

    public function reopen(Request $request)
    {
        abort_unless(Auth::user()->hasRole('superadmin'), 403, 'Hanya superadmin yang dapat membuka final.');

        [$role, $month] = $this->context($request);
        $count = $this->snapshots->reopenMonth($month);

        return $this->back($role, $month)
            ->with('success', "Final dibuka ({$count} baris dihapus). Halaman kembali menghitung dari data saat ini.");
    }

    // ---------------------------------------------------------

    private function resolveReport(string $role, Carbon $month, ?int $branchId, array $userIds): array
    {
        $report = $this->resolveReportRaw($role, $month, $branchId, $userIds);
        $allowed = array_flip(array_map('intval', $userIds));
        $report['rows'] = array_values(array_filter($report['rows'], fn ($row) => isset($allowed[(int) $row['user']->id])));
        $totals = array_values(array_filter(array_map(fn ($row) => $row['total']['percent'] ?? null, $report['rows']), fn ($value) => $value !== null));
        $report['stats'] = [
            'users' => count($report['rows']),
            'scored' => count($totals),
            'average' => $totals ? round(array_sum($totals) / count($totals), 1) : null,
            'attention' => count(array_filter($report['rows'], fn ($row) => ($row['excluded'] ?? 0) > 0 || ! empty($row['coverage']) || ! empty($row['composition']['issue']))),
        ];

        return $report;
    }

    private function resolveReportRaw(string $role, Carbon $month, ?int $branchId, array $userIds): array
    {
        $final = $this->snapshots->load($role, $month, $branchId, $userIds);

        if ($final) {
            return $final + ['mode' => 'final'];
        }

        $report = $this->presenter->build($role, $month, $branchId, $userIds);
        $report['mode'] = $month->gte(now()->startOfMonth()) ? 'running' : 'unfinalized';
        $report['finalized_at'] = null;

        return $report;
    }

    private function candidateUsers(string $role, ?int $branchId, string $search): Builder
    {
        $query = User::query()->select('users.id', 'users.name', 'users.username')
            ->where('users.is_active', true)->role($role);

        if ($role === 'manager') {
            $query->whereDoesntHave('roles', fn ($q) => $q->where('name', 'korwil'));
        } elseif (in_array($role, ['staff', 'kadiv'], true)) {
            $exclude = $role === 'staff' ? ['korwil', 'manager', 'kadiv'] : ['korwil', 'manager'];
            $query->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', $exclude));
        }

        $visible = $this->visibility->visibleUserIds(Auth::user(), $role);
        if ($visible !== null) {
            $query->whereIn('users.id', $visible);
        }

        $viewer = Auth::user();
        if ($this->isKadivScoped($viewer)) {
            if ($role === 'kadiv') {
                $query->where('users.id', $viewer->id);
            } elseif ($role === 'staff') {
                if ($viewer->division_id) {
                    $query->where('users.division_id', $viewer->division_id);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }
        }

        if ($role === 'fo') {
            $map = $this->org->foBranchMap();
            if ($branchId) {
                $map = array_filter($map, fn ($id) => $id === $branchId);
                $query->whereIn('users.id', array_keys($map));
            }
        }

        $search = trim($search);
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('users.name', 'like', "%{$search}%")
                ->orWhere('users.username', 'like', "%{$search}%"));
        }

        return $query->orderBy('users.name');
    }

    private function isKadivScoped(User $viewer): bool
    {
        $executiveRoles = array_values(array_diff(KpiVisibilityService::FULL_ACCESS_ROLES, ['marketing']));

        return $viewer->hasRole('kadiv') && ! $viewer->hasAnyRole($executiveRoles);
    }

    /** @return array{0:string,1:Carbon,2:?int} */
    private function context(Request $request): array
    {
        $request->validate(['search'=>'nullable|string|max:120']);
        // $role = $request->input('role', 'fo');
        $role = $request->input('role') ?: $this->defaultRole();
        abort_unless(array_key_exists($role, self::ROLES), 404);

        $month = $this->templates->month($request->input('month'));
        $branchId = $role === 'fo' ? ((int) $request->input('branch_id') ?: null) : null;

        return [$role, $month, $branchId];
    }

    private function back(string $role, Carbon $month)
    {
        return redirect()->route('kpi-reconciliation.index', ['role' => $role, 'month' => $month->format('Y-m')]);
    }

    /** Jabatan pertama yang punya data untuk dilihat user ini (staf langsung ke Staff, bukan FO kosong). */
    private function defaultRole(): string
    {
        $viewer = Auth::user();

        foreach (array_keys(self::ROLES) as $role) {
            if ($this->visibility->visibleUserIds($viewer, $role) !== []) {
                return $role;
            }
        }

        return 'fo';
    }
}
