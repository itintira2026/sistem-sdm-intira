<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class TaskPeople
{
    public const ROLES = ['korwil' => 'Korwil', 'manager' => 'AM', 'kadiv' => 'Kadiv', 'staff' => 'Staff', 'fo' => 'FO'];

    public static function filterRole(Builder $query, ?string $role): Builder
    {
        if (! isset(self::ROLES[$role])) {
            return $query;
        }
        $higher = array_slice(array_keys(self::ROLES), 0, array_search($role, array_keys(self::ROLES)));

        return $query->whereHas('roles', fn ($q) => $q->where('name', $role))
            ->when($higher, fn ($q) => $q->whereDoesntHave('roles', fn ($r) => $r->whereIn('name', $higher)));
    }

    public static function label($user): string
    {
        foreach (self::ROLES as $role => $label) {
            if ($user->hasRole($role)) {
                return $label;
            }
        }

        return $user->getRoleNames()->map(fn ($role) => ucwords(str_replace('_', ' ', $role)))->implode(', ');
    }

    public static function creatorLabel($user): string
    {
        foreach (['superadmin' => 'Superadmin', 'ketua' => 'Ketua', 'direktur_utama' => 'Direktur Utama', 'direktur_bisnis' => 'Direktur Bisnis', 'direktur_operasional' => 'Direktur Operasional', 'kadiv' => 'Kadiv'] as $role => $label) {
            if ($user->hasRole($role)) {
                return $label;
            }
        }

        return self::label($user) ?: 'Lainnya';
    }
}
