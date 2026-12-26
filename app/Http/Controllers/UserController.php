<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Karyawan;
use App\Models\SimpananAccount;
use App\Models\BranchUser;
use App\Models\User;
use App\Services\TaskWeightService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    // public function index()
    // {
    //     $users = User::with('roles')->latest()->paginate(10);
    //     $roles = Role::all();

    //     return view('management_data.user.index', compact('users', 'roles'));
    // }

    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $role    = $request->get('role');
        $search  = $request->get('search');

        $users = User::with(['roles', 'branchAssignments.branch'])
            ->when($role, function ($query) use ($role) {
                $query->whereHas('roles', function ($q) use ($role) {
                    $q->where('name', $role);
                });
            })
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage)
            ->withQueryString(); // 🔥 penting

        $roles = Role::all();

        if ($request->header('X-Live-Search') === '1') {
            return response()->view('management_data.user.partials.results', compact('users'))
                ->header('X-Live-Search', '1')->header('Cache-Control', 'no-store, private');
        }

        return view('management_data.user.index', compact(
            'users',
            'roles',
            'perPage',
            'role',
            'search'
        ));
    }

    public function create()
    {
        $roles = Role::all();
        $branches = \App\Models\Branch::all();
        $nextKodeKaryawan = Karyawan::generateNextKode('KRY');

        return view('management_data.user.create', compact('roles', 'branches', 'nextKodeKaryawan'));
    }

    public function store(Request $request)
    {
        $useDefaultPassword = $request->boolean('use_default_password');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => $useDefaultPassword ? 'nullable|string' : 'required|string|min:8|confirmed',
            'role' => 'required|exists:roles,name',
            'branch_id' => 'nullable|exists:branches,id',
            'is_active' => 'boolean',
            // Data Karyawan
            'kode_karyawan' => 'nullable|string|max:50|unique:karyawans,kode_karyawan',
            'nik' => 'nullable|string|max:50',
            'wilayah' => 'nullable|string|max:120',
            'jabatan' => 'nullable|string|max:120',
            'nama_bank' => 'nullable|string|max:60',
            'no_rekening' => 'nullable|string|max:60',
            'tanggal_masuk' => 'nullable|date',
            'buat_rekening_simpanan' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($validated, $request, $useDefaultPassword) {
            $isActive = $request->boolean('is_active', true);
            $rawPassword = $useDefaultPassword ? 'password' : $validated['password'];

            $user = User::create([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'password' => bcrypt($rawPassword),
                'is_active' => $isActive,
            ]);

            $user->assignRole($validated['role']);

            $kode = !empty($validated['kode_karyawan'])
                ? strtoupper(trim($validated['kode_karyawan']))
                : Karyawan::generateNextKode('KRY');

            $karyawan = Karyawan::create([
                'user_id' => $user->id,
                'kode_karyawan' => $kode,
                'nik' => $validated['nik'] ?? null,
                'nama' => $user->name,
                'wilayah' => $validated['wilayah'] ?? null,
                'jabatan' => $validated['jabatan'] ?? null,
                'nama_bank' => $validated['nama_bank'] ?? null,
                'no_rekening' => $validated['no_rekening'] ?? null,
                'tanggal_masuk' => $validated['tanggal_masuk'] ?? null,
                'status' => $isActive ? 'AKTIF' : 'NON AKTIF',
            ]);

            if ($request->boolean('buat_rekening_simpanan', true)) {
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
        });

        return redirect()->route('users.index')
            ->with('success', 'Pengguna, Data Karyawan, dan Rekening Simpanan berhasil ditambahkan.');
    }

    public function show(User $user)
    {
        $user->load(['roles', 'branches', 'karyawan.simpananAccount']);

        return view('management_data.user.show', compact('user'));
    }

    // public function edit(User $user)
    // {
    //     $roles = Role::all();
    //     $branches = Branch::all();
    //     $user->load(['roles', 'branches']);

    //     return view('management_data.user.edit', compact('user', 'roles', 'branches'));
    // }
    public function edit(User $user, TaskWeightService $weightService)
    {
        // Role KPI (struktural) diatur lewat Set Role KPI, bukan di sini.
        $roles = Role::whereNotIn('name', [
            'owner',
            'ketua',
            'direktur_utama',
            'direktur_bisnis',
            'direktur_operasional',
            'kadiv',
            'staff',
            'korwil',
        ])->get();

        $branches = Branch::all();
        $user->load(['roles', 'branches']);

        $openTasks = $weightService->openWeightedAssignments($user);
        $openTaskCount = $openTasks->count();
        $openTaskTitles = $openTasks->take(3)->map(fn($a) => $a->task->title)->all();

        $activeBranchCount = BranchUser::where('user_id', $user->id)
            ->where('is_active', true)
            ->count();

        return view('management_data.user.edit', compact(
            'user',
            'roles',
            'branches',
            'openTaskCount',
            'openTaskTitles',
            'activeBranchCount'
        ));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => [
                'required',
                'string',
                'max:255',
                Rule::unique('users', 'username')->ignore($user->id)
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id)
            ],
            'phone' => 'nullable|string|max:20',
            'role' => 'required|exists:roles,name',
            'branches' => 'required|array|min:1',
            'branches.*' => 'exists:branches,id',
            'password' => 'nullable|string|min:8|confirmed',
            'profile_photo' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'is_active' => 'nullable|boolean',
            'branch_managers' => 'nullable|array',
            'branch_managers.*' => 'boolean',
        ]);

        $mutation = app(\App\Services\TaskAccountMutationService::class);
        \Illuminate\Support\Facades\DB::transaction(function () use ($request,$user,$validated,$mutation) {
        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        $before = $mutation->capture($user);
        // Update basic info
        $user->name = $validated['name'];
        $user->username = $validated['username'];
        $user->email = $validated['email'];
        $user->phone = $validated['phone'] ?? null;
        $user->is_active = $request->has('is_active') ? true : false;

        // Update password if provided
        if ($request->filled('password')) {
            $user->password = Hash::make($validated['password']);
        }

        // Handle profile photo upload
        if ($request->hasFile('profile_photo')) {
            // Delete old photo if exists
            if ($user->profile_photo) {
                Storage::disk('public')->delete($user->profile_photo);
            }
            $user->profile_photo = $request->file('profile_photo')->store('profile_photos', 'public');
        }

        $user->save();

        // Update role using Spatie
        // $user->syncRoles([$validated['role']]);
        $structuralRoles = [
            'owner',
            'ketua',
            'direktur_utama',
            'direktur_bisnis',
            'direktur_operasional',
            'kadiv',
            'staff',
            'korwil'
        ];

        $keptRoles = $user->getRoleNames()->intersect($structuralRoles)->values()->all();

        $user->syncRoles(array_merge([$validated['role']], $keptRoles));

        // Sync branches with manager status
        // First, remove all existing branch assignments
        // $user->branchAssignments()->delete();

        // // Then, add new assignments
        // foreach ($validated['branches'] as $branchId) {
        //     $isManager = isset($request->branch_managers[$branchId]) && $request->branch_managers[$branchId];
        //     $user->assignToBranch($branchId, $isManager);
        // }


        // Nonaktifkan SEMUA assignment lama milik user ini (aktif maupun tidak),
        // query langsung ke tabel branch_users, tidak lewat relasi yang sudah difilter
        BranchUser::where('user_id', $user->id)->update(['is_active' => false]);

        // Aktifkan / buat baru sesuai pilihan form saat ini
        foreach ($validated['branches'] as $branchId) {
            $isManager = isset($request->branch_managers[$branchId]) && $request->branch_managers[$branchId];

            BranchUser::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'branch_id' => $branchId,
                ],
                [
                    'is_manager' => $isManager,
                    'is_active' => true,
                ]
            );
        }

        $mutation->sync($user,$before);
        });
        return redirect()->route('users.index')
            ->with('success', 'Pengguna berhasil diperbarui!');
    }

    public function destroy(User $user)
    {
        $user->delete();

        return redirect()->route('users.index')
            ->with('success', 'Pengguna berhasil dihapus');
    }

    public function activate(User $user)
    {
        $user->update(['is_active' => true]);

        return redirect()->route('users.index')
            ->with('success', 'Pengguna berhasil diaktifkan');
    }

    public function deactivate(User $user)
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $mutation = app(\App\Services\TaskAccountMutationService::class);
            $before = $mutation->capture($user);
            $user->update(['is_active'=>false]);
            $mutation->sync($user,$before);
        });

        return redirect()->route('users.index')
            ->with('success', 'Pengguna berhasil dinonaktifkan');
    }
}
