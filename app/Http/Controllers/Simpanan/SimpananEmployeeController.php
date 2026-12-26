<?php

namespace App\Http\Controllers\Simpanan;

use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\SimpananSetting;
use App\Models\SimpananWithdrawal;
use App\Services\SimpananService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class SimpananEmployeeController extends Controller
{
    public function __construct(protected SimpananService $service) {}

    public function index()
    {
        $user = auth()->user();
        $setting = SimpananSetting::current();

        $karyawan = Karyawan::with('simpananAccount')->where('user_id', $user->id)->first();

        // Fallback otomatis cocokkan berdasarkan nama jika belum ter-link
        if (!$karyawan) {
            $karyawan = Karyawan::with('simpananAccount')
                ->whereNull('user_id')
                ->whereRaw('UPPER(TRIM(nama)) = ?', [mb_strtoupper(trim($user->name))])
                ->first();

            if ($karyawan) {
                $karyawan->update(['user_id' => $user->id]);
            }
        }

        $account = $karyawan?->simpananAccount;
        if ($account) {
            $account->setRelation('karyawan', $karyawan);
        }

        $transactions = $account
            ? $account->transactions()->paginate(15)
            : collect();

        $withdrawals = $account
            ? $account->withdrawals()->with('approver')->latest('created_at')->limit(15)->get()
            : collect();

        return view('simpanan.my', compact('account', 'karyawan', 'setting', 'transactions', 'withdrawals'));
    }

    public function requestWithdrawal(Request $request)
    {
        $user = auth()->user();
        $karyawan = Karyawan::with('simpananAccount')->where('user_id', $user->id)->first();
        $account = $karyawan?->simpananAccount;

        if (!$karyawan || !$account) {
            return redirect()
                ->route('simpanan-saya.index')
                ->with('error', 'Rekening simpanan Anda belum terdaftar. Silakan hubungi HR atau Finance.');
        }

        $validated = $request->validate([
            'jumlah_diajukan' => ['required', 'numeric', 'min:1000'],
            'no_rekening_tujuan' => ['required', 'string', 'max:60'],
            'alasan' => ['nullable', 'string', 'max:500'],
        ]);

        // Simpan nomor rekening ke master karyawan jika sebelumnya masih kosong
        if (empty($karyawan->no_rekening) && !empty($validated['no_rekening_tujuan'])) {
            $karyawan->update(['no_rekening' => $validated['no_rekening_tujuan']]);
        }

        $withdrawal = $this->service->requestWithdrawal(
            $account,
            (int) $user->id,
            (float) $validated['jumlah_diajukan'],
            $validated['no_rekening_tujuan'],
            $validated['alasan'] ?? null
        );

        return redirect()
            ->route('simpanan-saya.index')
            ->with('success', "Pengajuan penarikan {$withdrawal->kode_pengajuan} berhasil dibuat! Silakan download dokumen PDF lalu kirim ke WA Admin untuk proses verifikasi & approval.")
            ->with('new_withdrawal_id', $withdrawal->id);
    }

    public function downloadPdf(SimpananWithdrawal $withdrawal)
    {
        $user = auth()->user();

        if ((int) $withdrawal->user_id !== (int) $user->id) {
            abort(403);
        }

        $withdrawal->load(['account.karyawan']);
        $account = $withdrawal->account;
        $karyawan = $account->karyawan;
        $setting = SimpananSetting::current();
        $data = $withdrawal->buildBreakdown();

        $pdf = Pdf::loadView('simpanan.pdf.withdrawal', compact('withdrawal', 'account', 'karyawan', 'setting', 'data'))
            ->setPaper('a4', 'portrait');

        return $pdf->download("Draft-Penarikan-{$withdrawal->kode_pengajuan}.pdf");
    }

    public function cancelWithdrawal(SimpananWithdrawal $withdrawal)
    {
        $user = auth()->user();

        if ((int) $withdrawal->user_id !== (int) $user->id) {
            abort(403);
        }

        if ($withdrawal->status !== 'pending') {
            return redirect()
                ->route('simpanan-saya.index')
                ->with('error', 'Pengajuan yang sudah diproses tidak dapat dibatalkan.');
        }

        $withdrawal->update(['status' => 'cancelled']);

        return redirect()
            ->route('simpanan-saya.index')
            ->with('success', "Pengajuan {$withdrawal->kode_pengajuan} telah dibatalkan.");
    }
}
