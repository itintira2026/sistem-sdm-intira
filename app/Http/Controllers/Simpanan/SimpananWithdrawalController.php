<?php

namespace App\Http\Controllers\Simpanan;

use App\Http\Controllers\Controller;
use App\Models\SimpananSetting;
use App\Models\SimpananWithdrawal;
use App\Services\SimpananService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class SimpananWithdrawalController extends Controller
{
    public function __construct(protected SimpananService $service) {}

    public function index(Request $request)
    {
        $status = $request->get('status', 'pending');

        $query = SimpananWithdrawal::with(['account.karyawan', 'user', 'approver'])->latest('created_at');

        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('kode_pengajuan', 'like', "%{$s}%")
                    ->orWhereHas('account.karyawan', function ($qk) use ($s) {
                        $qk->where('nama', 'like', "%{$s}%")
                            ->orWhere('kode_karyawan', 'like', "%{$s}%");
                    });
            });
        }

        $withdrawals = $query->paginate(20)->withQueryString();

        $counts = [
            'pending' => SimpananWithdrawal::where('status', 'pending')->count(),
            'approved' => SimpananWithdrawal::where('status', 'approved')->count(),
            'rejected' => SimpananWithdrawal::where('status', 'rejected')->count(),
            'all' => SimpananWithdrawal::count(),
        ];

        return view('simpanan.withdrawals', compact('withdrawals', 'status', 'counts'));
    }

    public function approve(Request $request, SimpananWithdrawal $withdrawal)
    {
        $validated = $request->validate([
            'catatan_admin' => ['nullable', 'string', 'max:500'],
            'lampiran' => ['nullable', 'array', 'max:3'],
            'lampiran.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
            'bukti_transfer' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ], [
            'lampiran.max' => 'Maksimal 3 file lampiran yang dapat diunggah sekaligus.',
        ]);

        $paths = [];
        if ($request->hasFile('lampiran')) {
            foreach ($request->file('lampiran') as $file) {
                $paths[] = $file->store('simpanan/lampiran_approval', 'public');
            }
        } elseif ($request->hasFile('bukti_transfer')) {
            $paths[] = $request->file('bukti_transfer')->store('simpanan/bukti_transfer', 'public');
        }

        $this->service->approveWithdrawal(
            $withdrawal,
            (int) auth()->id(),
            $validated['catatan_admin'] ?? null,
            $paths[0] ?? null,
            $paths[2] ?? null,
            $paths[1] ?? null
        );

        return redirect()
            ->route('simpanan.withdrawals.index', ['status' => 'pending'])
            ->with('success', "Pengajuan {$withdrawal->kode_pengajuan} berhasil disetujui.");
    }

    public function reject(Request $request, SimpananWithdrawal $withdrawal)
    {
        $validated = $request->validate([
            'catatan_admin' => ['required', 'string', 'max:500'],
        ]);

        $this->service->rejectWithdrawal(
            $withdrawal,
            (int) auth()->id(),
            $validated['catatan_admin']
        );

        return redirect()
            ->route('simpanan.withdrawals.index', ['status' => 'pending'])
            ->with('success', "Pengajuan {$withdrawal->kode_pengajuan} telah ditolak.");
    }

    public function downloadPdf(SimpananWithdrawal $withdrawal)
    {
        $withdrawal->load(['account.karyawan']);
        $account = $withdrawal->account;
        $karyawan = $account->karyawan;
        $setting = SimpananSetting::current();
        $data = $withdrawal->buildBreakdown();

        $pdf = Pdf::loadView('simpanan.pdf.withdrawal', compact('withdrawal', 'account', 'karyawan', 'setting', 'data'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream("Draft-Penarikan-{$withdrawal->kode_pengajuan}.pdf");
    }
}
