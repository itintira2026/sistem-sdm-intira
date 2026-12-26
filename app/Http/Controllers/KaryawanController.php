<?php

namespace App\Http\Controllers;

use App\Exports\KaryawanTemplateExport;
use App\Imports\KaryawanImport;
use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class KaryawanController extends Controller
{
    public function index(Request $request)
    {
        $query = Karyawan::query()->with(['user', 'simpananAccount']);

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('nama', 'like', "%{$s}%")
                    ->orWhere('kode_karyawan', 'like', "%{$s}%")
                    ->orWhere('nik', 'like', "%{$s}%")
                    ->orWhere('no_rekening', 'like', "%{$s}%")
                    ->orWhere('jabatan', 'like', "%{$s}%");
            });
        }

        if ($request->filled('status')) {
            if ($request->status === 'RESIGN') {
                $query->whereNotNull('tanggal_resign');
            } else {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('wilayah')) {
            $query->where('wilayah', $request->wilayah);
        }

        $karyawans = $query->orderBy('nama')->paginate(25)->withQueryString();

        $stats = [
            'total' => Karyawan::count(),
            'aktif' => Karyawan::where('status', 'AKTIF')->count(),
            'non_aktif' => Karyawan::where('status', 'NON AKTIF')->count(),
            'resign' => Karyawan::whereNotNull('tanggal_resign')->count(),
        ];

        $wilayahList = Karyawan::whereNotNull('wilayah')
            ->where('wilayah', '!=', '')
            ->distinct()
            ->orderBy('wilayah')
            ->pluck('wilayah');

        $unlinkedUsers = User::whereDoesntHave('karyawan')
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'is_active']);

        return view('karyawan.index', compact('karyawans', 'stats', 'wilayahList', 'unlinkedUsers'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'exists:users,id', 'unique:karyawans,user_id'],
            'kode_karyawan' => ['nullable', 'string', 'max:50', 'unique:karyawans,kode_karyawan'],
            'nik' => ['nullable', 'string', 'max:50'],
            'nama' => ['required', 'string', 'max:255'],
            'wilayah' => ['nullable', 'string', 'max:120'],
            'jabatan' => ['nullable', 'string', 'max:120'],
            'nama_bank' => ['nullable', 'string', 'max:60'],
            'no_rekening' => ['nullable', 'string', 'max:60'],
            'tanggal_masuk' => ['nullable', 'date'],
            'status' => ['required', 'in:AKTIF,NON AKTIF'],
            'buat_rekening_simpanan' => ['nullable', 'boolean'],
        ]);

        $validated['kode_karyawan'] = !empty($validated['kode_karyawan'])
            ? strtoupper(trim($validated['kode_karyawan']))
            : Karyawan::generateNextKode('KRY');

        $buatSimpanan = $request->boolean('buat_rekening_simpanan', true);
        unset($validated['buat_rekening_simpanan']);

        $karyawan = DB::transaction(function () use ($validated, $buatSimpanan) {
            $karyawan = Karyawan::create($validated);

            if ($buatSimpanan) {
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
            }

            return $karyawan;
        });

        return redirect()
            ->route('karyawan.index')
            ->with('success', "Data karyawan {$karyawan->kode_karyawan} ({$karyawan->nama}) berhasil ditambahkan.");
    }

    public function update(Request $request, Karyawan $karyawan)
    {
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
            'tanggal_resign' => ['nullable', 'date'],
            'alasan_resign' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'in:AKTIF,NON AKTIF'],
        ]);

        if (!empty($validated['tanggal_resign'])) {
            $validated['status'] = 'NON AKTIF';
        }

        $karyawan->update($validated);

        return redirect()
            ->route('karyawan.index')
            ->with('success', "Data karyawan {$karyawan->nama} berhasil diperbarui.");
    }

    public function resign(Request $request, Karyawan $karyawan)
    {
        $validated = $request->validate([
            'tanggal_resign' => ['required', 'date'],
            'alasan_resign' => ['nullable', 'string', 'max:500'],
            'nonaktifkan_user' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($karyawan, $validated, $request) {
            $karyawan->update([
                'tanggal_resign' => $validated['tanggal_resign'],
                'alasan_resign' => $validated['alasan_resign'] ?? null,
                'status' => 'NON AKTIF',
            ]);

            if ($request->boolean('nonaktifkan_user', true) && $karyawan->user) {
                $karyawan->user->update(['is_active' => false]);
            }
        });

        return redirect()
            ->route('karyawan.index')
            ->with('success', "Status resign untuk {$karyawan->nama} berhasil dicatat (per {$validated['tanggal_resign']}).");
    }

    public function reactivate(Request $request, Karyawan $karyawan)
    {
        DB::transaction(function () use ($karyawan, $request) {
            $karyawan->update([
                'tanggal_resign' => null,
                'alasan_resign' => null,
                'status' => 'AKTIF',
            ]);

            if ($request->boolean('aktifkan_user', true) && $karyawan->user) {
                $karyawan->user->update(['is_active' => true]);
            }
        });

        return redirect()
            ->route('karyawan.index')
            ->with('success', "Karyawan {$karyawan->nama} berhasil diaktifkan kembali.");
    }

    public function syncFromUsers()
    {
        $unlinkedUsers = User::with('branches')
            ->whereDoesntHave('karyawan')
            ->orderBy('name')
            ->get();

        if ($unlinkedUsers->isEmpty()) {
            return redirect()
                ->route('karyawan.index')
                ->with('success', 'Semua akun User sudah terhubung ke Data Karyawan.');
        }

        $created = 0;
        $linked = 0;

        DB::transaction(function () use ($unlinkedUsers, &$created, &$linked) {
            foreach ($unlinkedUsers as $user) {
                $existingByName = Karyawan::whereNull('user_id')
                    ->whereRaw('UPPER(TRIM(nama)) = ?', [mb_strtoupper(trim($user->name))])
                    ->first();

                if ($existingByName) {
                    $existingByName->update(['user_id' => $user->id]);
                    $linked++;
                    continue;
                }

                Karyawan::create([
                    'user_id' => $user->id,
                    'kode_karyawan' => Karyawan::generateNextKode('KRY'),
                    'nama' => $user->name,
                    'wilayah' => $user->branches->first()?->name,
                    'status' => $user->is_active ? 'AKTIF' : 'NON AKTIF',
                ]);
                $created++;
            }
        });

        return redirect()
            ->route('karyawan.index')
            ->with('success', "Tarik dari User selesai: {$created} karyawan baru dibuat, {$linked} karyawan lama berhasil ditautkan ke akun User.");
    }

    public function downloadTemplate(Request $request)
    {
        $scope = $request->get('scope') === 'incomplete' ? 'incomplete' : 'all';
        $suffix = $scope === 'incomplete' ? 'belum_terisi' : 'semua';
        $filename = "template_data_karyawan_{$suffix}_" . now()->format('Ymd') . '.xlsx';

        return Excel::download(new KaryawanTemplateExport($scope), $filename);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);

        $import = new KaryawanImport();
        Excel::import($import, $request->file('file'));

        $msg = "Import data karyawan selesai: {$import->createdCount} baru, {$import->updatedCount} diperbarui";
        if ($import->skippedCount > 0) {
            $msg .= ", {$import->skippedCount} dilewati";
        }
        $msg .= '.';

        return redirect()
            ->route('karyawan.index')
            ->with('success', $msg);
    }
}
