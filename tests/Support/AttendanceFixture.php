<?php

namespace Tests\Support;

use App\Models\Branch;
use App\Models\Presensi;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Spatie\Permission\Models\Role;

/** Unsaved example models. No production database or real attendance is accessed. */
class AttendanceFixture
{
    public static function data(string $state = 'before'): array
    {
        $user = (new User)->forceFill(['id' => 987, 'name' => 'Pengguna Contoh', 'username' => 'absensi-contoh', 'is_active' => true, 'profile_photo' => '/assets/icon-intira.png']);
        $user->setRelation('roles', new Collection([new Role(['name' => 'fo', 'guard_name' => 'web'])]));
        $branch = (new Branch)->forceFill(['id' => 501, 'name' => 'Cabang Contoh', 'latitude' => -6.2, 'longitude' => 106.816, 'timezone' => 'WIB', 'is_active' => true]);
        $branch->setRelation('pivot', (new Pivot)->forceFill(['is_manager' => false]));
        $userBranches = new Collection([$branch]);
        if ($state === 'long') {
            $user->name = 'Pengguna Contoh dengan Nama Lengkap yang Panjang';
            $branch->name = 'Cabang Contoh Wilayah Pelayanan dengan Nama Panjang';
            $second = clone $branch;
            $second->id = 502;
            $second->name = 'Cabang Kedua';
            $second->latitude = -6.8;
            $userBranches->push($second);
        }
        if ($state === 'no-branch') {
            $userBranches = new Collection;
        }
        $user->setRelation('branches', $userBranches);
        $statuses = match ($state) {
            'after' => ['CHECK_IN'],
            'break' => ['CHECK_IN', 'ISTIRAHAT_OUT'],
            'returned' => ['CHECK_IN', 'ISTIRAHAT_OUT', 'ISTIRAHAT_IN'],
            'complete' => ['CHECK_IN', 'ISTIRAHAT_OUT', 'ISTIRAHAT_IN', 'CHECK_OUT'],
            'many' => array_merge(['CHECK_IN'], array_merge(...array_fill(0, 8, ['ISTIRAHAT_OUT', 'ISTIRAHAT_IN']))),
            default => [],
        };
        $todayPresensis = new Collection(array_map(function ($status, $index) use ($branch) {
            $record = (new Presensi)->forceFill(['id' => $index + 1, 'user_id' => 987, 'tanggal' => '2026-11-15', 'jam' => '2026-11-15 '.sprintf('%02d:%02d:00', 8 + intdiv($index, 4), ($index % 4) * 10), 'status' => $status, 'jarak' => 0]);

            return $record->setRelation('branch', $branch);
        }, $statuses, array_keys($statuses)));
        $activeBranch = $userBranches->first();

        return compact('user', 'userBranches', 'activeBranch', 'todayPresensis');
    }
}
