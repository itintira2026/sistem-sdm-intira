<?php

namespace App\Services\Template;

/** Aturan siapa boleh menyusun template per orang. Murni, tanpa database. */
final class TemplateAuthority
{
    /** @param array<string,array<int,string>> $managers jenis subjek => role yang boleh menyusun */
    public function __construct(private array $managers) {}

    /** @param array<int,string> $roles */
    public function kindOf(array $roles): ?string
    {
        if (in_array('kadiv', $roles, true)) {
            return 'kadiv';
        }

        return in_array('staff', $roles, true) ? 'staff' : null;
    }

    /** @param array<int,string> $managerRoles */
    public function canManage(array $managerRoles, ?int $managerDivisionId, string $subjectKind, ?int $subjectDivisionId): bool
    {
        if (in_array('superadmin', $managerRoles, true)) {
            return true;
        }

        $allowed = $this->managers[$subjectKind] ?? [];

        if (! array_intersect($allowed, $managerRoles)) {
            return false;
        }

        // Kadiv hanya untuk staf di divisinya sendiri
        if ($subjectKind === 'staff') {
            return $managerDivisionId !== null && $managerDivisionId === $subjectDivisionId;
        }

        return true;
    }
}
