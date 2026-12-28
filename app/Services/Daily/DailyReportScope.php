<?php

namespace App\Services\Daily;

/** Aturan siapa boleh melihat laporan harian staf dan Kadiv. Murni, tanpa database. */
final class DailyReportScope
{
    /** @param array<int,string> $fullAccessRoles */
    public function __construct(private array $fullAccessRoles) {}

    /** @param array<int,string> $roles */
    public function isFull(array $roles): bool
    {
        return (bool) array_intersect($this->fullAccessRoles, $roles);
    }

    /** @param array<int,string> $viewerRoles */
    public function canViewPerson(
        array $viewerRoles,
        ?int $viewerDivisionId,
        bool $isSelf,
        string $ownerKind,
        ?int $ownerDivisionId
    ): bool {
        if ($isSelf || $this->isFull($viewerRoles)) {
            return true;
        }

        // Laporan Kadiv hanya untuk dirinya dan pimpinan
        if ($ownerKind !== 'staff') {
            return false;
        }

        return in_array('kadiv', $viewerRoles, true)
            && $viewerDivisionId !== null
            && $viewerDivisionId === $ownerDivisionId;
    }
}
