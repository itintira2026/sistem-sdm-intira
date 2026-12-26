<?php

namespace App\Http\Controllers\Simpanan;

use App\Http\Controllers\Controller;
use App\Models\SimpananSyncLog;
use App\Services\SimpananService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SimpananSyncController extends Controller
{
    public function __construct(protected SimpananService $service) {}

    public function index(Request $request)
    {
        $bulan = (int) $request->get('bulan', now()->subMonth()->format('n'));
        $tahun = (int) $request->get('tahun', now()->subMonth()->format('Y'));

        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) now()->format('n');
        }

        $defaultPeriodeStatus = Carbon::createFromDate($tahun, $bulan, 1)->addMonth()->format('Y-m');
        $preview = $this->service->previewSyncFromPayroll($bulan, $tahun);
        $syncLogs = SimpananSyncLog::with('syncedBy')->latest('id')->paginate(15);

        return view('simpanan.sync', compact(
            'bulan',
            'tahun',
            'defaultPeriodeStatus',
            'preview',
            'syncLogs'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'bulan' => ['required', 'integer', 'between:1,12'],
            'tahun' => ['required', 'integer', 'between:2020,2100'],
            'periode_status' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'update_status' => ['nullable', 'boolean'],
        ]);

        $syncLog = $this->service->executeSyncFromPayroll(
            (int) $validated['bulan'],
            (int) $validated['tahun'],
            $validated['periode_status'] ?? null,
            (bool) $request->boolean('update_status'),
            (int) auth()->id()
        );

        return redirect()
            ->route('simpanan.sync.index', ['bulan' => $validated['bulan'], 'tahun' => $validated['tahun']])
            ->with(
                'success',
                "Sync Payroll {$syncLog->periode_aktivitas} selesai: {$syncLog->jumlah_karyawan} karyawan diproses dengan total setoran Rp " .
                number_format((float) $syncLog->total_setoran, 0, ',', '.') . '.'
            );
    }
}
