<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;

/** Composition permissions are distinct from permissions to edit result templates. */
class KpiCompositionAccess
{
    private const LABELS = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil', 'staff' => 'Staff', 'kadiv' => 'Kadiv'];

    private const LEADERS = ['ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional'];

    public function __construct(private KpiCompositionService $compositions) {}

    public function roles(User $actor): array
    {
        if ($actor->hasRole('superadmin')) {
            return self::LABELS;
        }

        $allowed = $actor->hasRole('kadiv') ? ['fo', 'manager', 'korwil', 'staff'] : [];
        if ($actor->hasAnyRole(self::LEADERS)) {
            $allowed[] = 'kadiv';
        }

        return array_intersect_key(self::LABELS, array_flip($allowed));
    }

    public function canManagePerson(User $actor, User $person, string $role): bool
    {
        if (! in_array($role, ['staff', 'kadiv'], true) || ! array_key_exists($role, $this->roles($actor))
            || ! $person->is_active || $this->compositions->role($person) !== $role) {
            return false;
        }

        return $actor->hasRole('superadmin') || $role === 'kadiv'
            || ((int) $actor->division_id > 0 && (int) $actor->division_id === (int) $person->division_id);
    }

    public function people(User $actor, string $role): Collection
    {
        if (! in_array($role, ['staff', 'kadiv'], true) || ! array_key_exists($role, $this->roles($actor))) {
            return collect();
        }

        return User::role($role)->where('is_active', true)->with(['roles', 'division'])
            ->when($role === 'staff' && ! $actor->hasRole('superadmin'), fn ($q) => $q->where('division_id', $actor->division_id))
            ->orderBy('name')->get()
            ->filter(fn ($person) => $this->canManagePerson($actor, $person, $role))->values();
    }
}
