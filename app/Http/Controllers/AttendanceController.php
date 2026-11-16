<?php

namespace App\Http\Controllers;

use App\Models\Presensi;
use App\Models\Branch;
use App\Models\ClosingCabang;
use Illuminate\Http\Request;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Decoders\BinaryImageDecoder;
use Intervention\Image\Exceptions\DecoderException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use App\Helpers\TimeHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceController extends Controller
{
    // ==========================
    // INDEX
    // ==========================

    public function index()
    {
        $user = auth()->user();

        // Ambil absensi hari ini beserta relasi branch (eager load)
        $todayPresensis = Presensi::with('branch')
            ->where('user_id', $user->id)
            ->whereDate('tanggal', now()->toDateString())
            ->orderBy('jam', 'asc')
            ->get();

        // Ambil semua branch aktif user
        $userBranches  = $user->branches()->get();

        // Cabang aktif: ambil dari session jika ada, fallback ke cabang pertama
        $activeBranchId = session('active_branch_id');
        $activeBranch   = $activeBranchId
            ? $userBranches->firstWhere('id', $activeBranchId) ?? $userBranches->first()
            : $userBranches->first();

        return view('attendance.index', compact(
            'user',
            'todayPresensis',
            'userBranches',
            'activeBranch'
        ));
    }

    // ==========================
    // SWITCH BRANCH (opsional, untuk branch switcher di header)
    // ==========================

    public function switchBranch(Request $request, $branchId)
    {
        $user     = auth()->user();
        $branches = $user->branches()->get();

        // Pastikan branch valid untuk user ini
        if (!$branches->contains('id', $branchId)) {
            return back()->with('error', 'Cabang tidak valid.');
        }

        session(['active_branch_id' => $branchId]);

        return back()->with('success', 'Cabang berhasil diganti.');
    }

    // ==========================
    // STORE
    // ==========================

    public function store(Request $request)
    {
       
            // Validasi
            $request->validate([
                'status'    => 'required|in:CHECK_IN,CHECK_OUT,ISTIRAHAT_IN,ISTIRAHAT_OUT',
                'latitude'  => 'required|numeric',
                'longitude' => 'required|numeric',
                'photo'     => 'required|string',
                'photo_outfit'  => 'nullable|image|max:5120',
                // Tambahan:
                'kategori'     => 'nullable|array',
                'kategori.*'   => 'nullable|string|in:laci,gudang,ruang_pelayanan,gembok',
                'foto'         => 'nullable|array',
                'foto.*'       => 'nullable|image|max:2048',
            ], [
                'photo_outfit.max' => 'Ukuran foto outfit maksimal 5 MB.',
                'photo_outfit.image' => 'File yang diupload harus berupa gambar.',
            ]);

            $user = auth()->user();

            if ($request->hasFile('photo_outfit')) {

    $file = $request->file('photo_outfit');

    if ($file->getSize() > (5 * 1024 * 1024)) {
        return back()
            ->withInput()
            ->with('error', 'Foto outfit tidak boleh lebih dari 5 MB.');
    }
}
            // ==========================
            // CEK BRANCH USER
            // ==========================
            $branches = $user->branches()->get();

            if ($branches->isEmpty()) {
                //  dd('masuk sini');
                return back()->with('error', 'Anda tidak terdaftar di cabang manapun. Hubungi administrator.');
            }

            // ==========================
            // CARI CABANG TERDEKAT
            // ==========================
            $nearestBranch = null;
            $minDistance   = PHP_FLOAT_MAX;
            $distances     = [];

            foreach ($branches as $branch) {
                if (!$branch->latitude || !$branch->longitude) {
                    continue;
                }

                $distance = $this->calculateDistance(
                    (float) $request->latitude,
                    (float) $request->longitude,
                    (float) $branch->latitude,
                    (float) $branch->longitude
                );

                $distances[$branch->id] = [
                    'branch'   => $branch,
                    'distance' => $distance,
                ];

                if ($distance < $minDistance) {
                    $minDistance   = $distance;
                    $nearestBranch = $branch;
                }
            }

            if (!$nearestBranch) {
                return back()->with('error', 'Data koordinat cabang tidak lengkap. Hubungi administrator.');
            }

            // ==========================
            // VALIDASI RADIUS
            // ==========================
            $maxDistance = 150; // meter

            if ($minDistance > $maxDistance) {
                $branchDistances = [];
                foreach ($distances as $data) {
                    $branchDistances[] = '• ' . $data['branch']->name . ': ' . round($data['distance']) . ' m';
                }

                return back()->with(
                    'error',
                    'Anda berada di luar radius semua cabang.<br>' .
                        implode('<br>', $branchDistances) .
                        '<br>Maksimal radius: ' . $maxDistance . ' meter.'
                );
            }

            $branch = $nearestBranch;

            // ==========================
            // CEK LOGIKA ABSENSI HARI INI
            // ==========================
            $today = Presensi::where('user_id', $user->id)
                ->whereDate('tanggal', now()->toDateString())
                ->get();

            $hasCheckIn      = $today->where('status', 'CHECK_IN')->isNotEmpty();
            $hasCheckOut     = $today->where('status', 'CHECK_OUT')->isNotEmpty();
            $istirahatInCount  = $today->where('status', 'ISTIRAHAT_IN')->count();
            $istirahatOutCount = $today->where('status', 'ISTIRAHAT_OUT')->count();

            switch ($request->status) {
                case 'CHECK_IN':
                    if ($hasCheckIn) {
                        return back()->with('error', 'Anda sudah CHECK IN hari ini.');
                    }
                    break;

                case 'CHECK_OUT':
                    if (!$hasCheckIn) {
                        return back()->with('error', 'Anda belum melakukan CHECK IN.');
                    }
                    if ($hasCheckOut) {
                        return back()->with('error', 'Anda sudah CHECK OUT hari ini.');
                    }
                    // Tidak boleh checkout kalau sedang istirahat
                    if ($istirahatOutCount > $istirahatInCount) {
                        return back()->with('error', 'Anda sedang ISTIRAHAT. Silakan ISTIRAHAT IN terlebih dahulu.');
                    }
                    break;

                case 'ISTIRAHAT_OUT':
                    if (!$hasCheckIn) {
                        return back()->with('error', 'Anda belum melakukan CHECK IN.');
                    }
                    if ($hasCheckOut) {
                        return back()->with('error', 'Anda sudah melakukan CHECK OUT.');
                    }
                    // Tidak boleh istirahat out kalau sedang istirahat (sudah out tapi belum in)
                    if ($istirahatOutCount > $istirahatInCount) {
                        return back()->with('error', 'Anda sedang dalam ISTIRAHAT. Silakan ISTIRAHAT IN terlebih dahulu.');
                    }
                    break;

                case 'ISTIRAHAT_IN':
                    if (!$hasCheckIn) {
                        return back()->with('error', 'Anda belum melakukan CHECK IN.');
                    }
                    // Harus sudah ada ISTIRAHAT_OUT lebih dulu
                    if ($istirahatOutCount === 0) {
                        return back()->with('error', 'Anda belum melakukan ISTIRAHAT OUT.');
                    }
                    // Tidak boleh istirahat in kalau sudah seimbang (sudah balik)
                    if ($istirahatInCount >= $istirahatOutCount) {
                        return back()->with('error', 'Anda sudah melakukan ISTIRAHAT IN.');
                    }
                    break;
            }


            // ==========================
            // SIMPAN FOTO
            // ==========================

            // Definisikan path dulu
            $manager = new ImageManager(new Driver());

            $dateFolder = now()->format('Y/m/d');

            // ubah ekstensi ke webp
            $imageName = 'absen_' . now()->format('Y-m-d-H-i-s') . '_' . $user->name . '.webp';

            $imagePath       = 'absensi/' . $dateFolder . '/' . $user->name . '/' . $imageName;
            $imagePathOutfit = null;

            // ==========================
            // FOTO SELFIE (BASE64)
            // ==========================
            $photoData = $request->photo;

            if (str_contains($photoData, ';base64,')) {
                $photoData = substr($photoData, strpos($photoData, ',') + 1);
            }

            $photoData = str_replace(' ', '+', $photoData);
            $decoded   = base64_decode($photoData, true);

            if ($decoded === false || $decoded === '') {
                return back()->with('error', 'Foto kamera tidak dapat dibaca. Silakan ambil foto ulang lalu coba lagi.');
            }

            try {
                // The input has already been base64-decoded: only accept image bytes.
                $image = $manager->read($decoded, BinaryImageDecoder::class)->toWebp(75);
            } catch (DecoderException $exception) {
                return back()->with('error', 'Foto kamera tidak dapat dibaca. Silakan ambil foto ulang lalu coba lagi.');
            }

            // buat folder
            Storage::disk('public')->makeDirectory('absensi/' . $dateFolder . '/' . $user->name);

            // simpan
            Storage::disk('public')->put($imagePath, (string) $image);


            // ==========================
            // FOTO OUTFIT (UPLOAD FILE)
            // ==========================
            if ($request->hasFile('photo_outfit')) {

                $imagePathOutfit = 'absensi-outfit/' . $dateFolder . '/' . $user->name . '/' . $imageName;

                Storage::disk('public')->makeDirectory('absensi-outfit/' . $dateFolder . '/' . $user->name);

                $file = $request->file('photo_outfit');

                // proses ke webp
                $imageOutfit = $manager->read($file->getPathname())
                    ->toWebp(75);

                // simpan
                Storage::disk('public')->put($imagePathOutfit, (string) $imageOutfit);
            }

            // gunakan cabang terdekat yang sudah didapat sebelumnya
            $branch = $nearestBranch;

            $branchTime = TimeHelper::getBranchTime($branch->id);
            // ==========================
            // SIMPAN DATA PRESENSI
            // ==========================
            $presensi = Presensi::create([
                'user_id'    => $user->id,
                'branch_id'  => $branch->id,
                // 'tanggal'    => now()->toDateString(),
                'status'     => $request->status,
                // 'jam'        => now()->format('H:i:s'),
                'tanggal'    => $branchTime->toDateString(),
                'jam'        => $branchTime->format('H:i:s'),
                'latitude'   => $request->latitude,
                'longitude'  => $request->longitude,
                'wilayah'    => $branch->name,
                'photo'      => $imagePath,
                'photo_outfit'      => $imagePathOutfit,
                'jarak'      => round($minDistance),
                'keterangan' => 'Absensi via mobile di ' . $branch->name,
            ]);
            // ==========================
            // FOTO CLOSING CABANG
            // ==========================
            if ($request->hasFile('foto')) {
                $fotoFiles   = $request->file('foto');
                $kategoriArr = $request->input('kategori', []);

                foreach ($fotoFiles as $index => $fotoFile) {
                    if (!$fotoFile || !$fotoFile->isValid()) {
                        continue;
                    }

                    $kategori    = $kategoriArr[$index] ?? null;
                    $closingName = 'closing_' . now()->format('Y-m-d-H-i-s') . '_' . $index . '_' . $user->name . '.webp';
                    $closingPath = 'absensi-closing/' . $dateFolder . '/' . $user->name . '/' . $closingName;

                    Storage::disk('public')->makeDirectory('absensi-closing/' . $dateFolder . '/' . $user->name);

                    $imageClosing = $manager->read($fotoFile->getPathname())
                        ->toWebp(75);

                    Storage::disk('public')->put($closingPath, (string) $imageClosing);

                    ClosingCabang::create([
                        'presensi_id' => $presensi->id,
                        'kategori'    => $kategori,
                        'foto'        => $closingPath,
                    ]);
                }
            }


            // ==========================
            // RESPONSE SUKSES
            // ==========================
            $statusMessages = [
                'CHECK_IN'     => 'Selamat bekerja! Check In berhasil.',
                'CHECK_OUT'    => 'Hati-hati di jalan! Check Out berhasil.',
                'ISTIRAHAT_IN' => 'Selamat bekerja kembali!',
                'ISTIRAHAT_OUT' => 'Selamat beristirahat!',
            ];

            $message = $statusMessages[$request->status] ?? 'Absensi berhasil.';
            DB::commit();
            return back()->with(
                'success',
                $message . ' (Cabang: ' . $branch->name . ', Jarak: ' . round($minDistance) . 'm)'
            );  
    }

    // ==========================
    // HELPER: HITUNG JARAK (Haversine)
    // ==========================

    private function calculateDistance($lat1, $lon1, $lat2, $lon2): float
    {
        $earthRadius = 6371000; // meter

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    public function riwayat(Request $request)
    {
        $user  = auth()->user();
        $bulan = $request->get('bulan', now()->format('Y-m')); // format: 2025-03

        [$tahun, $bln] = explode('-', $bulan);

        // Ambil semua presensi bulan tersebut dengan relasi branch
        $presensis = Presensi::with(['branch', 'closingCabangs'])
            ->where('user_id', $user->id)
            ->whereYear('tanggal', $tahun)
            ->whereMonth('tanggal', $bln)
            ->orderBy('tanggal', 'asc')
            ->orderBy('jam', 'asc')
            ->get();

        // Group per tanggal
        $grouped = $presensis->groupBy(fn($p) => $p->tanggal->format('Y-m-d'));

        // Hitung summary
        $totalHadir     = 0;
        $totalTerlambat = 0;
        $totalIzin      = 0;

        foreach ($grouped as $tanggal => $entries) {
            $checkIn = $entries->where('status', 'CHECK_IN')->first();
            if (!$checkIn) continue;

            $totalHadir++;

            // Cek izin/sakit
            if ($checkIn->keterangan && (
                str_contains(strtolower($checkIn->keterangan), 'izin') ||
                str_contains(strtolower($checkIn->keterangan), 'sakit')
            )) {
                $totalIzin++;
                continue;
            }

            // Cek terlambat
            $jamCI = \Carbon\Carbon::parse($checkIn->jam);
            $hour  = $jamCI->hour;
            $late  = false;

            if ($hour >= 8 && $hour < 12) {
                $late = $jamCI->gt(\Carbon\Carbon::parse($tanggal . ' 08:00:00'));
            } elseif ($hour > 13 && $hour <= 21) {
                $late = $jamCI->gt(\Carbon\Carbon::parse($tanggal . ' 13:00:00'));
            }

            if ($late) $totalTerlambat++;
        }

        $summary = [
            'total_hadir'     => $totalHadir,
            'total_terlambat' => $totalTerlambat,
            'total_izin'      => $totalIzin,
            'total_alpha'     => 0, // bisa dikembangkan dengan data jadwal kerja
        ];

        return view('attendance.riwayat', compact('user', 'bulan', 'grouped', 'summary'));
    }
}
