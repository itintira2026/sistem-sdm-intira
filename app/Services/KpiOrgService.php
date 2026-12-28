<?php

namespace App\Services;

use App\Models\BranchUser;
use App\Models\User;

class KpiOrgService
{
    /** @return array<int,int> [foUserId => branchId], cabang aktif terbaru tiap FO */
    public function foBranchMap(): array
    {
        $foIds = User::role('fo')->where('is_active', true)->pluck('users.id');

        return BranchUser::whereIn('user_id', $foIds)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'user_id', 'branch_id'])
            ->groupBy('user_id')
            ->map(fn($rows) => (int) $rows->last()->branch_id)
            ->all();
    }

    /** @return array<int,int> id cabang yang dipegang (is_manager aktif) */
    public function managedBranchIds(User $user): array
    {
        return BranchUser::where('user_id', $user->id)
            ->where('is_active', true)
            ->where('is_manager', true)
            ->pluck('branch_id')
            ->map(fn($id) => (int) $id)
            ->all();
    }

    /** @return array<int,int> id FO yang cabang aktifnya termasuk daftar */
    public function foIdsInBranches(array $foBranchMap, array $branchIds): array
    {
        $set = array_flip($branchIds);

        return array_values(array_keys(array_filter($foBranchMap, fn($b) => isset($set[$b]))));
    }

    /** @return array<int,int> id semua FO aktif */
    public function activeFoIds(): array
    {
        return User::role('fo')->where('is_active', true)
            ->pluck('users.id')->map(fn($id) => (int) $id)->all();
    }
    /** @return array<int,array{name:string,branches:array<int,string>}> FO dengan lebih dari satu penugasan cabang aktif */
    public function foWithMultipleBranches(): array
    {
        $foIds = User::role('fo')->where('is_active', true)->pluck('users.id');

        return BranchUser::whereIn('user_id', $foIds)
            ->where('is_active', true)
            ->with(['user:id,name', 'branch:id,name'])
            ->get()
            ->groupBy('user_id')
            ->filter(fn($rows) => $rows->count() > 1)
            ->map(fn($rows) => [
                'name'     => $rows->first()->user?->name ?? '-',
                'branches' => $rows->map(fn($r) => $r->branch?->name ?? '-')->values()->all(),
            ])
            ->values()
            ->all();
    }
}
