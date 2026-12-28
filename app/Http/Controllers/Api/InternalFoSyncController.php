<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchUser;
use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class InternalFoSyncController extends Controller
{
    public function sync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'password_hash' => ['nullable', 'string'],
            'password' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
            'branches' => ['nullable', 'array'],
            'branches.*.code' => ['nullable', 'string', 'max:100'],
            'branches.*.name' => ['nullable', 'string', 'max:255'],
            'employee' => ['nullable', 'array'],
            'employee.nik' => ['nullable', 'string', 'max:50'],
            'employee.hire_date' => ['nullable', 'date'],
        ]);

        $email = trim($validated['email']);
        $requestedUsername = trim($validated['username']);
        $isActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true;

        $result = DB::transaction(function () use ($validated, $email, $requestedUsername, $isActive) {
            $foRole = Role::findOrCreate('fo', 'web');

            // 1. Cari user berdasarkan email (karena login pakai email), lalu fallback username
            //    (hanya anggap user sama via fallback username jika nama cocok, agar bentrok username user lain tetap jadi user baru)
            $user = User::where('email', $email)->first();

            if (!$user) {
                $byUsername = User::where('username', $requestedUsername)->first();
                if ($byUsername && mb_strtoupper(trim($byUsername->name)) === mb_strtoupper(trim($validated['name']))) {
                    $user = $byUsername;
                }
            }

            $isNew = $user === null;

            // Resolusi password (plain -> bcrypt, hash -> verbatim, fallback -> bcrypt('password'))
            $resolvedPassword = null;
            if (!empty($validated['password'])) {
                $resolvedPassword = bcrypt($validated['password']);
            } elseif (!empty($validated['password_hash'])) {
                $resolvedPassword = $validated['password_hash'];
            }

            if ($isNew) {
                $uniqueUsername = $this->makeUniqueUsername($requestedUsername);

                $user = User::create([
                    'division_id' => null,
                    'name' => $validated['name'],
                    'username' => $uniqueUsername,
                    'email' => $email,
                    'phone' => $validated['phone'] ?? null,
                    'password' => $resolvedPassword ?? bcrypt('password'),
                    'is_active' => $isActive,
                ]);

                $user->assignRole($foRole);
            } else {
                $user->name = $validated['name'];
                $user->email = $email;
                $user->is_active = $isActive;

                if (array_key_exists('phone', $validated) && $validated['phone'] !== null) {
                    $user->phone = $validated['phone'];
                }

                // Update username hanya jika tidak bentrok dengan user lain
                if ($user->username !== $requestedUsername) {
                    $usernameTaken = User::where('username', $requestedUsername)
                        ->where('id', '!=', $user->id)
                        ->exists();

                    if (!$usernameTaken) {
                        $user->username = $requestedUsername;
                    }
                }

                if ($resolvedPassword !== null) {
                    $user->password = $resolvedPassword;
                }

                $user->save();

                if (!$user->hasRole('fo')) {
                    $user->assignRole($foRole);
                }
            }

            // 2. Sinkronisasi cabang ke pivot branch_users (case-insensitive, auto-create jika belum ada)
            $matchedBranchIds = [];
            $syncedBranches = [];
            $firstBranchName = null;

            if (array_key_exists('branches', $validated) && is_array($validated['branches'])) {
                foreach ($validated['branches'] as $branchItem) {
                    $code = isset($branchItem['code']) ? trim((string) $branchItem['code']) : '';
                    $branchName = isset($branchItem['name']) ? trim((string) $branchItem['name']) : '';

                    if ($code === '' && $branchName === '') {
                        continue;
                    }

                    $branch = null;
                    if ($code !== '') {
                        $branch = Branch::whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->first();
                    }
                    if (!$branch && $branchName !== '') {
                        $branch = Branch::whereRaw('LOWER(name) = ?', [mb_strtolower($branchName)])->first();
                    }

                    // Auto-create cabang baru jika belum ada di tabel branches
                    if (!$branch) {
                        $newCode = $code !== '' ? $code : $this->makeUniqueBranchCode($branchName);
                        $newName = $branchName !== '' ? $branchName : $newCode;

                        $branch = Branch::create([
                            'code' => $newCode,
                            'name' => $newName,
                            'phone' => '-',
                            'address' => '-',
                            'is_active' => true,
                        ]);
                    }

                    $matchedBranchIds[] = $branch->id;
                    $syncedBranches[] = $branch->code ?: $branch->name;
                    $firstBranchName ??= $branch->name;

                    BranchUser::updateOrCreate(
                        [
                            'user_id' => $user->id,
                            'branch_id' => $branch->id,
                        ],
                        [
                            'is_manager' => false,
                            'is_active' => true,
                        ]
                    );
                }

                // Nonaktifkan assignment cabang lama yang tidak lagi ada di payload
                $deactivateQuery = BranchUser::where('user_id', $user->id)
                    ->where('is_active', true);

                if (!empty($matchedBranchIds)) {
                    $deactivateQuery->whereNotIn('branch_id', $matchedBranchIds);
                }

                $deactivateQuery->update(['is_active' => false]);
            }

            // 3. Sinkronisasi aman ke karyawans (+ simpanan_accounts):
            //    - Jika belum ada -> buat baru (baik user baru maupun user lama yang belum punya record karyawans)
            //    - Jika sudah ada -> hanya isi field nik / tanggal_masuk / wilayah yang masih kosong (tidak menimpa data manual HR)
            $employee = $validated['employee'] ?? [];
            $incomingNik = isset($employee['nik']) && trim((string) $employee['nik']) !== ''
                ? trim((string) $employee['nik'])
                : null;
            $incomingHireDate = !empty($employee['hire_date']) ? $employee['hire_date'] : null;

            $existingKaryawan = Karyawan::where('user_id', $user->id)->first();

            if (!$existingKaryawan) {
                $karyawan = Karyawan::create([
                    'user_id' => $user->id,
                    'kode_karyawan' => Karyawan::generateNextKode('KRY'),
                    'nik' => $incomingNik,
                    'nama' => $user->name,
                    'wilayah' => $firstBranchName,
                    'jabatan' => 'FO',
                    'tanggal_masuk' => $incomingHireDate,
                    'status' => $isActive ? 'AKTIF' : 'NON AKTIF',
                ]);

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
            } else {
                $dirty = false;
                if (empty($existingKaryawan->nik) && $incomingNik !== null) {
                    $existingKaryawan->nik = $incomingNik;
                    $dirty = true;
                }
                if (empty($existingKaryawan->tanggal_masuk) && $incomingHireDate !== null) {
                    $existingKaryawan->tanggal_masuk = $incomingHireDate;
                    $dirty = true;
                }
                if (empty($existingKaryawan->wilayah) && $firstBranchName !== null) {
                    $existingKaryawan->wilayah = $firstBranchName;
                    $dirty = true;
                }
                if ($dirty) {
                    $existingKaryawan->save();
                }

                SimpananAccount::firstOrCreate(
                    ['karyawan_id' => $existingKaryawan->id],
                    [
                        'saldo_pokok' => 0,
                        'saldo_wajib' => 0,
                        'saldo_sukarela' => 0,
                        'total_penarikan' => 0,
                        'total_saldo' => 0,
                    ]
                );
            }

            return [
                'user' => $user,
                'is_new' => $isNew,
                'synced_branches' => array_values(array_unique($syncedBranches)),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Akun FO berhasil disinkronkan.',
            'data' => [
                'id' => $result['user']->id,
                'email' => $result['user']->email,
                'username' => $result['user']->username,
                'is_new' => $result['is_new'],
                'synced_branches' => $result['synced_branches'],
            ],
        ], 200);
    }

    private function makeUniqueUsername(string $base): string
    {
        if (!User::where('username', $base)->exists()) {
            return $base;
        }

        $counter = 2;
        do {
            $candidate = substr($base, 0, 90) . '_' . $counter;
            $counter++;
        } while (User::where('username', $candidate)->exists());

        return $candidate;
    }

    private function makeUniqueBranchCode(string $name): string
    {
        $base = strtoupper(Str::slug($name, '-'));
        if ($base === '') {
            $base = 'BR';
        }
        $base = substr($base, 0, 40);

        if (!Branch::whereRaw('LOWER(code) = ?', [mb_strtolower($base)])->exists()) {
            return $base;
        }

        $counter = 2;
        do {
            $candidate = substr($base, 0, 35) . '-' . $counter;
            $counter++;
        } while (Branch::whereRaw('LOWER(code) = ?', [mb_strtolower($candidate)])->exists());

        return $candidate;
    }
}
