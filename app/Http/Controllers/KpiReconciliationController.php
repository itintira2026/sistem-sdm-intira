<?php

namespace App\Http\Controllers;

use App\Services\KpiVisibilityService;
use App\Services\Scoring\KpiReportFilter;
use App\Exports\KpiReportExport;
use App\Models\Branch;
use App\Services\KpiOrgService;
use App\Services\KpiReportPresenter;
use App\Services\KpiSnapshotService2;
use App\Services\ReportTemplateService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;


class KpiReconciliationController extends Controller
{
    // private const ROLES = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil'];
    private const ROLES = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil', 'kadiv' => 'Kadiv', 'staff' => 'Staff'];

    public function __construct(
        private ReportTemplateService $templates,
        private KpiReportPresenter $presenter,
        private KpiSnapshotService2 $snapshots,
        private KpiVisibilityService $visibility,
        private KpiReportFilter $filter,
        private KpiOrgService $org,
    ) {}

    public function index(Request $request)
    {
        [$role, $month, $branchId] = $this->context($request);
        $report = $this->resolveReport($role, $month, $branchId, (string)$request->query('search',''));


        return view('kpi-reconciliation.index', [
            'roles'        => self::ROLES,
            'role'         => $role,
            'month'        => $month,
            'branchId'     => $branchId,
            'scoped' => $this->visibility->visibleUserIds(Auth::user(), $role) !== null,
            'branches'     => Branch::orderBy('name')->get(),
            'report'       => $report,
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

        $report = $this->resolveReport($role, $month, $branchId, (string)$request->query('search',''));

        if (empty($report['rows'])) {
            return back()->with('error', 'Tidak ada data untuk diexport. Pastikan template bulan ini sudah aktif.');
        }

        return Excel::download(
            new KpiReportExport($report),
            "rekonsiliasi_kpi_{$role}_{$month->format('Y-m')}.xlsx"
        );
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

    private function resolveReport(string $role, Carbon $month, ?int $branchId, string $search = ''): array
    {
        $report = $this->resolveReportRaw($role, $month, $branchId);

        return $this->filter->search($this->filter->onlyUsers($report, $this->visibility->visibleUserIds(Auth::user(), $role)), $search);
    }

    private function resolveReportRaw(string $role, Carbon $month, ?int $branchId): array
    {
        $final = $this->snapshots->load($role, $month, $branchId);

        if ($final) {
            return $final + ['mode' => 'final'];
        }

        $report = $this->presenter->build($role, $month, $branchId);
        $report['mode'] = $month->gte(now()->startOfMonth()) ? 'running' : 'unfinalized';
        $report['finalized_at'] = null;

        return $report;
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
