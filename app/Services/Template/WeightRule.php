<?php

namespace App\Services\Template;

/** Aturan bobot item KPI dalam satu template. Murni. */
final class WeightRule
{
    /** @param array<int,?float> $weights bobot semua item KPI, null = belum diisi */
    public function check(array $weights): ?string
    {
        if (empty($weights)) {
            return null;
        }

        $filled = array_values(array_filter($weights, fn($w) => $w !== null));

        if (empty($filled)) {
            return null; // tanpa bobot: semua item KPI sama rata
        }

        if (count($filled) !== count($weights)) {
            return 'Sebagian field KPI sudah berbobot dan sebagian belum. Isi bobot semua field KPI, atau kosongkan semuanya.';
        }

        $total = round((float) array_sum($filled), 2);

        return abs($total - 100) > 0.01 ? "Total bobot KPI harus 100%. Sekarang {$total}%." : null;
    }
}
