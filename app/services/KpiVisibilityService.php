<?php

namespace App\Services;

use App\Models\User;

class KpiVisibilityService
{
    /** Pimpinan yang melihat semua hasil. Staff dan Kadiv diatur terpisah di bawah. */
    public const FULL_ACCESS_ROLES = [
        'superadmin',
        'marketing',
        'owner',
        'ketua',
        'direktur_utama',
        'direktur_bisnis',
        'direktur_operasional',
    ];

    public function __construct(
        private KpiOrgService $org,
        private RoleDailyReportAccess $people,
    ) {}

    /**
     * Id user yang boleh dilihat viewer untuk satu jabatan hasil.
     * null = semua, array kosong = tidak ada.
     *
     * @return array<int,int>|null
     */
    public function visibleUserIds(User $viewer, string $role): ?array
    {
        if ($viewer->hasAnyRole(self::FULL_ACCESS_ROLES)) {
            return null;
        }

        // Staff dan Kadiv: dirinya, staf di divisi Kadiv, dan pimpinan
        if (in_array($role, ['staff', 'kadiv'], true)) {
            return $this->people->ownersFor($viewer, $role)->pluck('id')->map(fn($id) => (int) $id)->all();
        }

        // Kadiv menyusun KPI FO, AM, dan Korwil, jadi tetap melihat hasilnya
        if ($viewer->hasRole('kadiv')) {
            return null;
        }

        // Korwil juga punya role manager, jadi korwil dicek lebih dulu
        if ($viewer->hasRole('korwil')) {
            $branchIds = $this->org->managedBranchIds($viewer);

            return match ($role) {
                'korwil'  => [(int) $viewer->id],
                'manager' => $this->amIdsInBranches($branchIds),
                'fo'      => $this->org->foIdsInBranches($this->org->foBranchMap(), $branchIds),
                default   => [],
            };
        }

        if ($viewer->hasRole('manager')) {
            $branchIds = $this->org->managedBranchIds($viewer);

            return match ($role) {
                'manager' => [(int) $viewer->id],
                'fo'      => $this->org->foIdsInBranches($this->org->foBranchMap(), $branchIds),
                default   => [],
            };
        }

        if ($viewer->hasRole('fo')) {
            return $role === 'fo' ? [(int) $viewer->id] : [];
        }

        return [];
    }

    /** @return array<int,int> AM (manager tanpa role korwil) yang memegang salah satu cabang */
    private function amIdsInBranches(array $branchIds): array
    {
        if (empty($branchIds)) {
            return [];
        }

        return User::role('manager')
            ->where('is_active', true)
            ->whereDoesntHave('roles', fn($q) => $q->where('name', 'korwil'))
            ->whereHas('branchAssignments', fn($q) => $q
                ->where('is_manager', true)
                ->whereIn('branch_id', $branchIds))
            ->pluck('users.id')
            ->map(fn($id) => (int) $id)
            ->all();
    }
}
