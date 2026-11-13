<?php

namespace App\Services;

use App\Models\User;
use App\Services\Daily\DailyReportScope;
use Illuminate\Support\Collection;

class RoleDailyReportAccess
{
    private const ORDER = ['korwil', 'manager', 'kadiv', 'staff'];

    public function __construct(private KpiOrgService $org) {}

    private function scope(): DailyReportScope
    {
        return new DailyReportScope(config('daily_report_fo.daily_report.full_access_roles', []));
    }

    public function ownerRole(User $owner): ?string
    {
        foreach (self::ORDER as $role) {
            if ($owner->hasRole($role)) {
                return $role;
            }
        }

        return null;
    }

    public function canView(User $viewer, User $owner): bool
    {
        $isSelf = (int) $viewer->id === (int) $owner->id;
        $viewerRoles = $viewer->getRoleNames()->all();

        if ($isSelf || $this->scope()->isFull($viewerRoles)) {
            return true;
        }

        $role = $this->ownerRole($owner);

        if ($role === null) {
            return false;
        }

        if (in_array($role, ['staff', 'kadiv'], true)) {
            return $this->scope()->canViewPerson(
                $viewerRoles,
                $viewer->division_id ? (int) $viewer->division_id : null,
                false,
                $role,
                $owner->division_id ? (int) $owner->division_id : null
            );
        }

        if ($role === 'manager') {
            return $viewer->hasRole('korwil')
                && array_intersect(
                    $this->org->managedBranchIds($viewer),
                    $this->org->managedBranchIds($owner)
                ) !== [];
        }

        return false; // korwil: hanya dirinya dan pimpinan
    }

    /** Pemilik laporan yang boleh dilihat viewer untuk satu jabatan. */
    public function ownersFor(User $viewer, string $role): Collection
    {
        $query = User::query()->where('is_active', true)->with(['roles', 'division']);

        $query = match ($role) {
            'korwil'  => $query->role('korwil'),
            'manager' => $query->role('manager')
                ->whereDoesntHave('roles', fn($q) => $q->where('name', 'korwil')),
            'kadiv'   => $query->role('kadiv')
                ->whereDoesntHave('roles', fn($q) => $q->whereIn('name', ['korwil', 'manager'])),
            'staff'   => $query->role('staff')
                ->whereDoesntHave('roles', fn($q) => $q->whereIn('name', ['korwil', 'manager', 'kadiv'])),
            default   => $query->whereRaw('1 = 0'),
        };

        return $query->orderBy('name')->get()
            ->filter(fn($u) => $this->canView($viewer, $u))
            ->values();
    }
}
