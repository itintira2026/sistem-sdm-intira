<?php

namespace App\Http\Controllers\Simpanan;

use App\Exports\SimpananBulkDepositTemplateExport;
use App\Exports\SimpananReportExport;
use App\Exports\SimpananTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\SimpananAccountImport;
use App\Imports\SimpananBulkDepositImport;
use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\SimpananSetting;
use App\Models\SimpananTransaction;
use App\Models\User;
use App\Services\SimpananService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SimpananAdminController extends Controller
{
    public function __construct(protected SimpananService $service) {}

    public function index(Request $request)
    {
        $summary = $this->service->getSummary(
            $request->get('status'),
            $request->get('wilayah'),
            $request->get('search')
        );
        $setting = SimpananSetting::current();

        $query = SimpananAccount::query()
            ->with('karyawan.user')
            ->join('karyawans', 'karyawans.id', '=', 'simpanan_accounts.karyawan_id')
            ->select('simpanan_accounts.*');

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('karyawans.nama', 'like', "%{$s}%")
                    ->orWhere('karyawans.kode_karyawan', 'like', "%{$s}%")
                    ->orWhere('karyawans.nik', 'like', "%{$s}%")
                    ->orWhere('karyawans.no_rekening', 'like', "%{$s}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('karyawans.status', $request->status);
        }

        if ($request->filled('wilayah')) {
            $query->where('karyawans.wilayah', $request->wilayah);
        }

        $accounts = $query->orderBy('karyawans.nama')->paginate(25)->withQueryString();

        $wilayahList = Karyawan::whereNotNull('wilayah')
            ->where('wilayah', '!=', '')
            ->distinct()
            ->orderBy('wilayah')
            ->pluck('wilayah');

        $karyawansWithoutAccount = Karyawan::whereDoesntHave('simpananAccount')
            ->orderBy('nama')
            ->get(['id', 'kode_karyawan', 'nama', 'wilayah', 'status']);

        $unlinkedUsers = User::whereDoesntHave('karyawan')
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'is_active']);

        return view('simpanan.index', compact(
            'summary',
            'setting',
            'accounts',
            'wilayahList',
            'karyawansWithoutAccount',
            'unlinkedUsers'
        ));
    }

    public function store(Request $request)
    {
        // Opsi 1: Buat rekening untuk karyawan yang sudah ada di master karyawans
        if ($request->filled('karyawan_id')) {
            $validated = $request->validate([
                'karyawan_id' => ['required', 'exists:karyawans,id', 'unique:simpanan_accounts,karyawan_id'],
            ]);

            $account = SimpananAccount::create([
                'karyawan_id' => $validated['karyawan_id'],
                'saldo_pokok' => 0,
                'saldo_wajib' => 0,
                'saldo_sukarela' => 0,
                'total_penarikan' => 0,
                'total_saldo' => 0,
            ]);

            $account->load('karyawan');

            return redirect()
                ->route('simpanan.show', $account)
                ->with('success', "Rekening simpanan {$account->kode_karyawan} ({$account->nama}) berhasil dibuat.");
        }

        // Opsi 2: Buat data karyawan baru sekaligus rekening simpanannya
        $validated = $request->validate([
            'user_id' => ['nullable', 'exists:users,id', 'unique:karyawans,user_id'],
            'kode_karyawan' => ['nullable', 'string', 'max:50', 'unique:karyawans,kode_karyawan'],
            'nik' => ['nullable', 'string', 'max:50'],
            'nama' => ['required', 'string', 'max:255'],
            'wilayah' => ['nullable', 'string', 'max:120'],
            'no_rekening' => ['nullable', 'string', 'max:60'],
            'status' => ['required', 'in:AKTIF,NON AKTIF'],
        ]);

        $validated['kode_karyawan'] = !empty($validated['kode_karyawan'])
            ? strtoupper(trim($validated['kode_karyawan']))
            : Karyawan::generateNextKode('KRY');

        $account = DB::transaction(function () use ($validated) {
            $karyawan = Karyawan::create($validated);

            return SimpananAccount::create([
                'karyawan_id' => $karyawan->id,
                'saldo_pokok' => 0,
                'saldo_wajib' => 0,
                'saldo_sukarela' => 0,
                'total_penarikan' => 0,
                'total_saldo' => 0,
            ]);
        });

        $account->load('karyawan');

        return redirect()
            ->route('simpanan.show', $account)
            ->with('success', "Rekening simpanan {$account->kode_karyawan} ({$account->nama}) berhasil ditambahkan.");
    }

    public function show(SimpananAccount $account)
    {
        $account->load(['karyawan.user']);
        $karyawan = $account->karyawan;
        $setting = SimpananSetting::current();

        $transactions = $account->transactions()->with(['creator', 'withdrawal'])->paginate(20);
        $withdrawals = $account->withdrawals()->with('approver')->limit(10)->get();

        $wajibPaidByMonth = SimpananTransaction::where('simpanan_account_id', $account->id)
            ->where('amount_wajib', '>', 0)
            ->whereNotNull('tahun')
            ->whereNotNull('bulan')
            ->selectRaw('tahun, bulan, SUM(amount_wajib) as total_wajib')
            ->groupBy('tahun', 'bulan')
            ->get()
            ->mapWithKeys(fn ($row) => [
                sprintf('%04d-%02d', $row->tahun, $row->bulan) => (float) $row->total_wajib,
            ])
            ->toArray();

        $sisaPokok = max(0, round((float) $setting->nominal_pokok - (float) $account->saldo_pokok, 2));

        $availableUsers = User::where(function ($q) use ($karyawan) {
            $q->whereDoesntHave('karyawan');
            if ($karyawan?->user_id) {
                $q->orWhere('id', $karyawan->user_id);
            }
        })->orderBy('name')->get(['id', 'name', 'username']);

        return view('simpanan.show', compact(
            'account',
            'karyawan',
            'setting',
            'wajibPaidByMonth',
            'sisaPokok',
            'transactions',
            'withdrawals',
            'availableUsers'
        ));
    }

    public function update(Request $request, SimpananAccount $account)
    {
        $karyawan = $account->karyawan;

        $validated = $request->validate([
            'user_id' => [
                'nullable',
                'exists:users,id',
                Rule::unique('karyawans', 'user_id')->ignore($karyawan->id),
            ],
            'kode_karyawan' => [
                'required',
                'string',
                'max:50',
                Rule::unique('karyawans', 'kode_karyawan')->ignore($karyawan->id),
            ],
            'nik' => ['nullable', 'string', 'max:50'],
            'nama' => ['required', 'string', 'max:255'],
            'wilayah' => ['nullable', 'string', 'max:120'],
            'jabatan' => ['nullable', 'string', 'max:120'],
            'nama_bank' => ['nullable', 'string', 'max:60'],
            'no_rekening' => ['nullable', 'string', 'max:60'],
            'tanggal_masuk' => ['nullable', 'date'],
            'status' => ['required', 'in:AKTIF,NON AKTIF'],
        ]);

        $karyawan->update($validated);

        return redirect()
            ->route('simpanan.show', $account)
            ->with('success', 'Data karyawan & rekening simpanan berhasil diperbarui.');
    }

    public function storeTransaction(Request $request, SimpananAccount $account)
    {
        $validated = $request->validate([
            'target_simpanan' => ['required', 'in:pokok,wajib,sukarela'],
            'jumlah' => ['required', 'numeric', 'min:1'],
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->recordTargetedManualDeposit(
            $account,
            $validated['target_simpanan'],
            (float) $validated['jumlah'],
            $validated['tanggal'],
            $validated['keterangan'] ?? null,
            (int) auth()->id()
        );

        $label = match ($validated['target_simpanan']) {
            'pokok' => 'Simpanan Pokok',
            'wajib' => 'Simpanan Wajib',
            default => 'Simpanan Sukarela',
        };

        return redirect()
            ->route('simpanan.show', $account)
            ->with('success', "{$label} sebesar Rp " . number_format((float) $validated['jumlah'], 0, ',', '.') . ' berhasil ditambahkan.');
    }

    public function cashflow(Request $request)
    {
        $query = SimpananTransaction::query()
            ->with(['account.karyawan', 'creator', 'withdrawal'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if ($request->filled('bulan')) {
            $query->where('bulan', (int) $request->bulan);
        }

        if ($request->filled('tahun')) {
            $query->where('tahun', (int) $request->tahun);
        }

        if ($request->filled('arus')) {
            if ($request->arus === 'masuk') {
                $query->where('total_amount', '>', 0);
            } elseif ($request->arus === 'keluar') {
                $query->where('total_amount', '<', 0);
            }
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('keterangan', 'like', "%{$s}%")
                    ->orWhereHas('account.karyawan', function ($qk) use ($s) {
                        $qk->where('nama', 'like', "%{$s}%")
                            ->orWhere('kode_karyawan', 'like', "%{$s}%");
                    });
            });
        }

        $totals = (clone $query)
            ->reorder()
            ->selectRaw('COALESCE(SUM(CASE WHEN total_amount > 0 THEN total_amount ELSE 0 END), 0) as total_masuk')
            ->selectRaw('COALESCE(SUM(CASE WHEN total_amount < 0 THEN ABS(total_amount) ELSE 0 END), 0) as total_keluar')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as arus_bersih')
            ->selectRaw('COUNT(*) as jumlah_transaksi')
            ->first();

        $transactions = $query->paginate(25)->withQueryString();

        $availableYears = SimpananTransaction::whereNotNull('tahun')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun');

        if ($availableYears->isEmpty()) {
            $availableYears = collect([(int) now()->format('Y')]);
        }

        return view('simpanan.cashflow', compact('transactions', 'totals', 'availableYears'));
    }

    public function updateTransaction(Request $request, SimpananTransaction $transaction)
    {
        $user = auth()->user();

        if ($transaction->isPastEditWindow()) {
            if (!$user || !$user->hasRole('superadmin')) {
                abort(403, 'Transaksi sudah melewati batas ralat H+3 hari. Hanya Superadmin yang dapat meralat.');
            }

            $request->validate([
                'confirm_override' => ['accepted'],
            ], [
                'confirm_override.accepted' => 'Konfirmasi Superadmin diperlukan untuk meralat transaksi yang melewati H+3 hari.',
            ]);
        }

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'amount_pokok' => ['required', 'numeric'],
            'amount_wajib' => ['required', 'numeric'],
            'amount_sukarela' => ['required', 'numeric'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->updateTransaction(
            $transaction,
            $validated['tanggal'],
            (float) $validated['amount_pokok'],
            (float) $validated['amount_wajib'],
            (float) $validated['amount_sukarela'],
            $validated['keterangan'] ?? null
        );

        return back()->with('success', 'Transaksi berhasil diralat dan saldo karyawan telah dihitung ulang otomatis.');
    }

    public function destroyTransaction(Request $request, SimpananTransaction $transaction)
    {
        $user = auth()->user();

        if ($transaction->isPastEditWindow()) {
            if (!$user || !$user->hasRole('superadmin')) {
                abort(403, 'Transaksi sudah melewati batas H+3 hari. Hanya Superadmin yang dapat menghapus.');
            }

            $request->validate([
                'confirm_override' => ['accepted'],
            ], [
                'confirm_override.accepted' => 'Konfirmasi Superadmin diperlukan untuk menghapus transaksi yang melewati H+3 hari.',
            ]);
        }

        $this->service->deleteTransaction($transaction);

        return back()->with('success', 'Transaksi berhasil dihapus dan saldo karyawan telah dihitung ulang otomatis.');
    }

    public function syncFromKaryawan()
    {
        $karyawans = Karyawan::whereDoesntHave('simpananAccount')->get();

        if ($karyawans->isEmpty()) {
            return redirect()
                ->route('simpanan.index')
                ->with('success', 'Semua Data Karyawan sudah memiliki rekening simpanan.');
        }

        $created = 0;
        DB::transaction(function () use ($karyawans, &$created) {
            foreach ($karyawans as $karyawan) {
                SimpananAccount::firstOrCreate(
                    ['karyawan_id' => $karyawan->id],
                    [
                        'saldo_pokok' => 0,
                        'saldo_wajib' => 0,
                        'saldo_sukarela' => 0,
                        'total_penarikan' => 0,
                        'total_saldo' => 0,
                    ]
                );
                $created++;
            }
        });

        return redirect()
            ->route('simpanan.index')
            ->with('success', "Tarik dari Data Karyawan selesai: {$created} rekening simpanan baru berhasil dibuat.");
    }

    public function storeBulkDeposit(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'jumlah' => ['required', 'numeric', 'min:1'],
            'wilayah' => ['nullable', 'string', 'max:120'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'skip_already_deposited' => ['nullable', 'boolean'],
        ]);

        $result = $this->service->recordBulkDeposit(
            (float) $validated['jumlah'],
            $validated['tanggal'],
            ($validated['wilayah'] ?? null) ?: null,
            $request->boolean('skip_already_deposited', true),
            $validated['keterangan'] ?? null,
            (int) auth()->id()
        );

        $msg = "Setoran massal selesai: {$result['processed']} karyawan diproses (total Rp " .
            number_format($result['total_amount'], 0, ',', '.') . ')';
        if ($result['skipped'] > 0) {
            $msg .= ", {$result['skipped']} dilewati karena sudah setor di bulan tersebut";
        }
        $msg .= '.';

        return redirect()
            ->route('simpanan.index')
            ->with('success', $msg);
    }

    public function downloadBulkDepositTemplate()
    {
        $filename = 'template_setoran_bulanan_' . now()->format('Ym') . '.xlsx';

        return Excel::download(new SimpananBulkDepositTemplateExport(), $filename);
    }

    public function importBulkDeposit(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'skip_already_deposited' => ['nullable', 'boolean'],
        ]);

        $import = new SimpananBulkDepositImport(
            $validated['tanggal'],
            $request->boolean('skip_already_deposited', true),
            $validated['keterangan'] ?? null,
            (int) auth()->id()
        );

        Excel::import($import, $request->file('file'));

        $msg = "Upload setoran bulanan selesai: {$import->processedCount} karyawan diproses (total Rp " .
            number_format($import->totalAmount, 0, ',', '.') . ')';
        if ($import->skippedCount > 0) {
            $msg .= ", {$import->skippedCount} dilewati";
        }
        $msg .= '.';

        return redirect()
            ->route('simpanan.index')
            ->with('success', $msg);
    }

    public function downloadTemplate(Request $request)
    {
        $scope = $request->get('scope') === 'incomplete' ? 'incomplete' : 'all';
        $suffix = $scope === 'incomplete' ? 'belum_terisi' : 'semua';
        $filename = "template_simpanan_karyawan_{$suffix}_" . now()->format('Ymd') . '.xlsx';

        return Excel::download(new SimpananTemplateExport($scope), $filename);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);

        $file = $request->file('file');
        $sheetName = null;

        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            if (method_exists($reader, 'listWorksheetNames')) {
                $sheetNames = $reader->listWorksheetNames($file->getRealPath());
                foreach ($sheetNames as $name) {
                    if (mb_strtoupper(trim($name)) === 'SALDO KARYAWAN') {
                        $sheetName = $name;
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            $sheetName = null;
        }

        $import = new SimpananAccountImport(
            'saldo_awal',
            (int) auth()->id(),
            $sheetName
        );

        Excel::import($import, $file);

        $res = $import->sheetImport;
        $msg = "Import selesai: {$res->createdCount} rekening baru ditambahkan, {$res->updatedCount} rekening diperbarui";
        if ($res->skippedCount > 0) {
            $msg .= ", {$res->skippedCount} baris dilewati";
        }
        $msg .= '.';

        return redirect()
            ->route('simpanan.index')
            ->with('success', $msg);
    }

    public function export(Request $request)
    {
        $filename = 'laporan_simpanan_karyawan_' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(
            new SimpananReportExport(
                $request->get('status'),
                $request->get('wilayah'),
                $request->get('search')
            ),
            $filename
        );
    }

    public function settings()
    {
        $setting = SimpananSetting::current();
        $history = SimpananSetting::with('updater')->latest('id')->limit(10)->get();

        return view('simpanan.settings', compact('setting', 'history'));
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'nominal_pokok' => ['required', 'numeric', 'min:0'],
            'nominal_wajib' => ['required', 'numeric', 'min:0'],
            'nomor_akta' => ['nullable', 'string', 'max:150'],
            'berlaku_mulai' => ['nullable', 'date'],
            'wa_admin' => ['nullable', 'string', 'max:30'],
            'nama_verifikator_finance' => ['nullable', 'string', 'max:120'],
        ]);

        SimpananSetting::create([
            'nominal_pokok' => $validated['nominal_pokok'],
            'nominal_wajib' => $validated['nominal_wajib'],
            'tahan_simpanan_pokok' => true,
            'nomor_akta' => $validated['nomor_akta'] ?? null,
            'berlaku_mulai' => $validated['berlaku_mulai'] ?? now()->toDateString(),
            'wa_admin' => $validated['wa_admin'] ?? null,
            'nama_verifikator_finance' => $validated['nama_verifikator_finance'] ?? null,
            'updated_by' => auth()->id(),
        ]);

        return redirect()
            ->route('simpanan.settings')
            ->with('success', 'Pengaturan akta & WhatsApp Admin berhasil diperbarui.');
    }
}
