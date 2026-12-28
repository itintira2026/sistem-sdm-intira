<?php

namespace App\Services\Scoring;

/**
 * Mesin skor KPI. Murni hitungan: tidak menyentuh database.
 * Pengambilan data (nilai, target, realisasi) dikerjakan class lain.
 */
final class KpiScorer
{
    /** rumus ratio: nilai / target */
    public function ratio(float $value, ?float $target): FieldScore
    {
        if ($target === null || $target <= 0) {
            return FieldScore::skipped(FieldScore::NO_TARGET);
        }

        return new FieldScore($this->clamp($value / $target));
    }

    /** rumus cap_actual: min(nilai, realisasi) / target */
    public function capActual(float $value, ?float $target, ?float $actual): FieldScore
    {
        if ($target === null || $target <= 0) {
            return FieldScore::skipped(FieldScore::NO_TARGET);
        }

        if ($actual === null) {
            return FieldScore::skipped(FieldScore::NO_ACTUAL);
        }

        return new FieldScore($this->clamp(min($value, $actual) / $target));
    }

    /**
     * cap_actual untuk banyak cabang: dibatasi per cabang, lalu digabung.
     *
     * @param array<int,array{value:float,target:?float,actual:?float}> $rows
     */
    public function capActualPooled(array $rows): FieldScore
    {
        $sumValue = 0.0;
        $sumTarget = 0.0;
        $used = 0;
        $skipped = 0;
        $status = FieldScore::NO_TARGET;

        foreach ($rows as $row) {
            $target = $row['target'] ?? null;
            $actual = $row['actual'] ?? null;

            if ($target === null || $target <= 0) {
                $skipped++;
                $status = FieldScore::NO_TARGET;
                continue;
            }

            if ($actual === null) {
                $skipped++;
                $status = FieldScore::NO_ACTUAL;
                continue;
            }

            $sumValue += min((float) $row['value'], (float) $actual);
            $sumTarget += (float) $target;
            $used++;
        }

        if ($used === 0) {
            return new FieldScore(null, $status, 0, $skipped);
        }

        return new FieldScore($this->clamp($sumValue / $sumTarget), FieldScore::OK, $used, $skipped);
    }
    /** rasio untuk banyak FO: jumlah nilai / jumlah target (FO tanpa target dikeluarkan) */
    public function ratioPooled(array $rows): FieldScore
    {
        $sumValue = 0.0;
        $sumTarget = 0.0;
        $used = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $target = $row['target'] ?? null;

            if ($target === null || $target <= 0) {
                $skipped++;
                continue;
            }

            $sumValue += (float) $row['value'];
            $sumTarget += (float) $target;
            $used++;
        }

        if ($used === 0) {
            return FieldScore::skipped(FieldScore::NO_TARGET, $skipped);
        }

        return new FieldScore($this->clamp($sumValue / $sumTarget), FieldScore::OK, $used, $skipped);
    }

    /** rumus threshold untuk satu nilai */
    public function threshold(float $value, ?float $limit, string $direction = 'lower_better'): FieldScore
    {
        if ($limit === null || $limit < 0) {
            return FieldScore::skipped(FieldScore::NO_TARGET);
        }

        return new FieldScore($this->thresholdScore($value, (float) $limit, $direction));
    }

    /**
     * threshold untuk banyak cabang: skor per cabang, lalu dirata-rata.
     *
     * @param array<int,array{value:float,limit:?float}> $rows
     */
    public function thresholdBranches(array $rows, string $direction = 'lower_better'): FieldScore
    {
        $scores = [];
        $skipped = 0;

        foreach ($rows as $row) {
            $limit = $row['limit'] ?? null;

            if ($limit === null || $limit < 0) {
                $skipped++;
                continue;
            }

            $scores[] = $this->thresholdScore((float) $row['value'], (float) $limit, $direction);
        }

        if (empty($scores)) {
            return FieldScore::skipped(FieldScore::NO_TARGET, $skipped);
        }

        return new FieldScore(array_sum($scores) / count($scores), FieldScore::OK, count($scores), $skipped);
    }

    /**
     * rumus green_count: jumlah cabang hijau / cabang yang bertarget hijau.
     *
     * @param array<int,array{green:bool,eligible:bool}> $rows
     */
    public function greenCount(array $rows): FieldScore
    {
        $eligible = 0;
        $green = 0;

        foreach ($rows as $row) {
            if (! ($row['eligible'] ?? false)) {
                continue;
            }

            $eligible++;

            if ($row['green'] ?? false) {
                $green++;
            }
        }

        if ($eligible === 0) {
            return FieldScore::skipped(FieldScore::NO_TARGET, count($rows));
        }

        return new FieldScore($this->clamp($green / $eligible), FieldScore::OK, $eligible, count($rows) - $eligible);
    }

    /**
     * Rata-rata skor yang bisa dinilai. Dipakai untuk persen divisi
     * (dari skor field) dan nilai akhir (dari persen divisi).
     *
     * @param array<int,FieldScore> $scores
     */
    public function combine(array $scores): FieldScore
    {
        $scored = array_values(array_filter($scores, fn(FieldScore $s) => $s->isScored()));
        $skipped = count($scores) - count($scored);

        if (empty($scored)) {
            return FieldScore::skipped($this->firstSkipStatus($scores), $skipped);
        }

        $sum = array_sum(array_map(fn(FieldScore $s) => $s->score, $scored));

        return new FieldScore($sum / count($scored), FieldScore::OK, count($scored), $skipped);
    }

    /** rumus pass_fail: lulus = 100%, kurang sedikit pun = 0% */
    public function passFail(float $value, ?float $limit, string $direction = 'higher_better'): FieldScore
    {
        if ($limit === null || $limit < 0) {
            return FieldScore::skipped(FieldScore::NO_TARGET);
        }

        return new FieldScore($this->passScore($value, $limit, $direction));
    }

    /**
     * pass_fail untuk banyak cabang.
     * mode 'share': proporsi cabang yang lulus. mode 'all': semua harus lulus, kalau tidak 0%.
     *
     * @param array<int,array{value:float,limit:?float}> $rows
     */
    public function passFailBranches(array $rows, string $direction = 'higher_better', string $mode = 'share'): FieldScore
    {
        $scores = [];
        $skipped = 0;

        foreach ($rows as $row) {
            $limit = $row['limit'] ?? null;

            if ($limit === null || $limit < 0) {
                $skipped++;
                continue;
            }

            $scores[] = $this->passScore((float) $row['value'], (float) $limit, $direction);
        }

        if (empty($scores)) {
            return FieldScore::skipped(FieldScore::NO_TARGET, $skipped);
        }

        $score = $mode === 'all' ? min($scores) : array_sum($scores) / count($scores);

        return new FieldScore($score, FieldScore::OK, count($scores), $skipped);
    }

    /**
     * Rata-rata berbobot. Yang tidak bisa dinilai dikeluarkan dan bobot sisanya
     * dinormalisasi. Kalau tidak ada satu pun bobot, jatuh ke rata-rata biasa.
     *
     * @param array<int,array{score:FieldScore,weight:?float}> $items
     */
    public function combineWeighted(array $items): FieldScore
    {
        $scored = array_values(array_filter($items, fn($i) => $i['score']->isScored()));
        $skipped = count($items) - count($scored);

        if (empty($scored)) {
            return FieldScore::skipped($this->firstSkipStatus(array_column($items, 'score')), $skipped);
        }

        $hasWeight = count(array_filter($scored, fn($i) => $i['weight'] !== null)) > 0;

        if (! $hasWeight) {
            return $this->combine(array_column($items, 'score'));
        }

        $sumWeight = 0.0;
        $sum = 0.0;

        foreach ($scored as $i) {
            $w = max(0.0, (float) ($i['weight'] ?? 0));
            $sumWeight += $w;
            $sum += $w * $i['score']->score;
        }

        if ($sumWeight <= 0) {
            return FieldScore::skipped(FieldScore::NO_TARGET, $skipped);
        }

        return new FieldScore($sum / $sumWeight, FieldScore::OK, count($scored), $skipped);
    }

    private function passScore(float $value, float $limit, string $direction): float
    {
        $value = round($value, 2);
        $limit = round($limit, 2);

        $pass = $direction === 'lower_better' ? $value <= $limit : $value >= $limit;

        return $pass ? 1.0 : 0.0;
    }

    private function thresholdScore(float $value, float $limit, string $direction): float
    {
        if ($direction === 'higher_better') {
            if ($value >= $limit) {
                return 1.0;
            }

            return $limit > 0 ? $this->clamp($value / $limit) : 0.0;
        }

        // lower_better
        if ($value <= $limit) {
            return 1.0;
        }

        if ($limit <= 0) {
            return 0.0;
        }

        return $this->clamp(1 - (($value - $limit) / $limit));
    }

    /** Penyebab pertama sebuah skor tidak bisa dinilai; bawaannya no_target. */
    private function firstSkipStatus(array $scores): string
    {
        foreach ($scores as $s) {
            if ($s->status !== FieldScore::OK) {
                return $s->status;
            }
        }

        return FieldScore::NO_TARGET;
    }
    private function clamp(float $score): float
    {
        return max(0.0, min(1.0, $score));
    }
}
