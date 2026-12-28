<?php

namespace App\Services\Scoring;

final class FieldScore
{
    public const OK = 'ok';
    public const NO_TARGET = 'no_target';
    public const NO_ACTUAL = 'no_actual';
    public const NO_DATA = 'no_data';
    public const UNSUPPORTED = 'unsupported';

    public function __construct(
        public readonly ?float $score,      // 0..1, null = tidak bisa dinilai
        public readonly string $status = self::OK,
        public readonly int $used = 1,      // jumlah baris/cabang yang ikut dihitung
        public readonly int $skipped = 0,   // jumlah yang dikeluarkan
    ) {}

    public static function skipped(string $status, int $skipped = 1): self
    {
        return new self(null, $status, 0, $skipped);
    }

    public function isScored(): bool
    {
        return $this->score !== null;
    }

    public function percent(int $decimals = 1): ?float
    {
        return $this->score === null ? null : round($this->score * 100, $decimals);
    }
}
