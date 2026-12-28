<?php

namespace App\Services\Template;

/** Aturan divisi pemilik field. Murni, tanpa database. */
final class FieldOwnership
{
    /**
     * @param array<int,string> $divisionCodes id divisi => kode
     * @param array<string,string> $aliases kode divisi => kunci divisi penilaian
     * @param array<int,string> $scoreKeys kunci divisi penilaian yang dikenal
     * @param array<string,string> $categoryDivisions kode kategori => kunci divisi penilaian
     */
    public function __construct(
        private array $divisionCodes,
        private array $aliases,
        private array $scoreKeys,
        private array $categoryDivisions,
    ) {}

    /** Kunci divisi penilaian milik pemilik, atau null kalau Umum atau bukan divisi penilaian. */
    public function ownerKey(?int $ownerId): ?string
    {
        if (! $ownerId) {
            return null;
        }

        $code = $this->divisionCodes[$ownerId] ?? null;

        if ($code === null) {
            return null;
        }

        $code = $this->aliases[$code] ?? $code;

        return in_array($code, $this->scoreKeys, true) ? $code : null;
    }

    public function scoringDivision(?string $scoreDivision, ?int $ownerId, ?string $categoryCode): ?string
    {
        if ($scoreDivision) {
            return $scoreDivision;
        }

        if ($key = $this->ownerKey($ownerId)) {
            return $key;
        }

        return $categoryCode ? ($this->categoryDivisions[$categoryCode] ?? null) : null;
    }

    /** Boleh disusun di template role (FO, AM, Korwil) bagian divisi ini? */
    public function listedInTemplate(?string $scoreDivision, ?int $ownerId, ?string $categoryCode, string $divisionKey): bool
    {
        if ($ownerId) {
            return $this->ownerKey($ownerId) === $divisionKey;
        }

        return $this->scoringDivision($scoreDivision, null, $categoryCode) === $divisionKey;
    }

    /** Boleh dipilih di template per orang? */
    public function selectableForPerson(?int $ownerId, ?int $personDivisionId, bool $alreadyUsed = false): bool
    {
        return $alreadyUsed
            || $ownerId === null
            || ($personDivisionId !== null && $ownerId === $personDivisionId);
    }

    public function canManage(bool $isSuper, ?int $actorDivisionId, ?int $ownerId): bool
    {
        return $isSuper || ($ownerId !== null && $actorDivisionId !== null && $ownerId === $actorDivisionId);
    }

    public function canSee(bool $isSuper, ?int $actorDivisionId, ?int $ownerId): bool
    {
        return $isSuper || $ownerId === null || ($actorDivisionId !== null && $ownerId === $actorDivisionId);
    }
}
