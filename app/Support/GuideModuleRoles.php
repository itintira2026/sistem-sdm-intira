<?php

namespace App\Support;

use App\Models\User;

final class GuideModuleRoles
{
    public const LABELS = [
        'fo' => 'FO', 'am' => 'AM', 'korwil' => 'Korwil', 'staff' => 'Staff',
        'kadiv' => 'Kadiv', 'direktur' => 'Direktur', 'ketua' => 'Ketua',
        'owner' => 'Owner', 'superadmin' => 'Superadmin',
    ];

    public function assigned(User $user): array
    {
        $map = ['superadmin' => 'superadmin', 'owner' => 'owner', 'ketua' => 'ketua',
            'direktur_utama' => 'direktur', 'direktur_bisnis' => 'direktur', 'direktur_operasional' => 'direktur',
            'kadiv' => 'kadiv', 'korwil' => 'korwil', 'staff' => 'staff', 'manager' => 'am', 'fo' => 'fo'];
        $result = [];
        foreach ($map as $role => $module) {
            if ($role === 'manager' && $user->hasRole('korwil')) {
                continue;
            }
            if ($user->hasRole($role)) {
                $result[$module] = self::LABELS[$module];
            }
        }

        return $result;
    }

    public function canDownload(User $user, string $role): bool
    {
        return array_key_exists($role, self::LABELS)
            && ($user->hasRole('superadmin') || array_key_exists($role, $this->assigned($user)));
    }
}
