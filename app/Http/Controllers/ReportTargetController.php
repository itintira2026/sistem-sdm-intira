<?php

namespace App\Http\Controllers;

use App\Exports\ReportTargetTemplateExport;
use App\Imports\ReportTargetImport;
use App\Services\ReportTargetService;
use App\Services\ReportTemplateService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class ReportTargetController extends Controller
{
    private const ROLES = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil'];

    private const LEVELS = [
        'user'   => 'Per orang (username)',
        'branch' => 'Per cabang (kode cabang)',
    ];

    public function __construct(
        private ReportTemplateService $templates,
        private ReportTargetService $targets,
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        [$role, $month, $level, $divisionKey] = $this->context($request);

        $items = $this->targets->kpiItems($role, $month, $level, $divisionKey);

        return view('report-targets.index', [
            'roles'        => self::ROLES,
            'levels'       => self::LEVELS,
            'role'         => $role,
            'level'        => $level,
            'month'        => $month,
            'divisionKey'  => $divisionKey,
            'divisions'    => config('daily_report_fo.score_divisions'),
            'isSuperadmin' => $user->hasRole('superadmin'),
            'editable'     => $this->templates->isMonthEditable($user, $month),
            'items'        => $items,
            'completeness' => $this->targets->completeness($items, $month, $role, $level),
        ]);
    }

    public function template(Request $request)
    {
        [$role, $month, $level, $divisionKey] = $this->context($request);

        $items = $this->targets->kpiItems($role, $month, $level, $divisionKey);

        if ($items->isEmpty()) {
            return $this->redirectBack($role, $month, $level, $divisionKey)
                ->with('error', 'Belum ada field KPI di template bulan ini untuk pilihan tersebut.');
        }

        [$headings, $rows] = $this->targets->templateSheet($items, $month, $role, $level);

        return Excel::download(
            new ReportTargetTemplateExport($headings, $rows),
            \App\Support\KpiTemplateFilename::make($role, [config('daily_report_fo.score_divisions.'.$divisionKey, $divisionKey)], $level, $month)
        );
    }

    public function import(Request $request)
    {
        $user = Auth::user();
        [$role, $month, $level, $divisionKey] = $this->context($request);
        app(\App\Services\KpiCompositionService::class)->assertEditable($month);

        if (! $this->templates->isMonthEditable($user, $month)) {
            return $this->redirectBack($role, $month, $level, $divisionKey)
                ->with('error', 'Target bulan yang sudah lewat hanya bisa diubah superadmin.');
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ], [
            'file.required' => 'File wajib diupload.',
            'file.mimes'    => 'File harus berformat Excel (.xlsx/.xls) atau CSV.',
            'file.max'      => 'Ukuran file maksimal 5MB.',
        ]);

        $items = $this->targets->kpiItems($role, $month, $level, $divisionKey);

        if ($items->isEmpty()) {
            return $this->redirectBack($role, $month, $level, $divisionKey)
                ->with('error', 'Belum ada field KPI di template bulan ini untuk pilihan tersebut.');
        }

        $import = new ReportTargetImport(
            $user->id,
            $role,
            $month,
            $level,
            $this->targets->columnMap($items)
        );

        Excel::import($import, $request->file('file'));

        if ($import->headerErrors) {
            return $this->redirectBack($role, $month, $level, $divisionKey)
                ->withErrors($import->headerErrors);
        }

        return $this->redirectBack($role, $month, $level, $divisionKey)
            ->with('success', "{$import->successCount} baris berhasil disimpan, {$import->failCount} baris gagal.")
            ->with('importResults', $import->results);
    }

    // ---------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------

    /** @return array{0:string,1:Carbon,2:string,3:string} */
    private function context(Request $request): array
    {
        $user = Auth::user();

        $role = $request->input('role', 'fo');
        abort_unless(array_key_exists($role, self::ROLES), 404);

        $level = $request->input('level', 'user');
        abort_unless(array_key_exists($level, self::LEVELS), 404);

        $month = $this->templates->month($request->input('month'));

        if ($user->hasRole('superadmin')) {
            $divisionKey = $request->input('division', 'bisnis');
            abort_unless(array_key_exists($divisionKey, config('daily_report_fo.score_divisions')), 404);
        } else {
            $divisionKey = $this->templates->kadivDivisionKey($user);
            abort_unless($divisionKey, 403, 'Divisi Anda tidak memiliki bagian target.');
        }

        return [$role, $month, $level, $divisionKey];
    }

    private function redirectBack(string $role, Carbon $month, string $level, string $divisionKey)
    {
        return redirect()->route('report-targets.index', [
            'role'     => $role,
            'month'    => $month->format('Y-m'),
            'level'    => $level,
            'division' => $divisionKey,
        ]);
    }
}
