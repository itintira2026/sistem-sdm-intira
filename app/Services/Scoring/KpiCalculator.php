<?php

namespace App\Services\Scoring;

/**
 * Menghitung nilai satu user dari spesifikasi item template dan data mentahnya.
 * Murni hitungan, tidak menyentuh database.
 *
 * spec : field_id, name, division, weight, formula, direction, collect_mode,
 *        input_source, limit_value, limit_mode, limit_base_field_id
 * data : [field_id => ['value' => ?float, 'target' => ?float, 'actual' => ?float]]
 */
final class KpiCalculator
{
    public function __construct(private KpiScorer $scorer) {}

    /**
     * @param array<int,array> $specs
     * @param array<int,array> $data
     * @param array<string,float|int> $divisionWeights
     * @return array{divisions: array, total: FieldScore}
     */
    public function scoreUser(array $specs, array $data, array $divisionWeights): array
    {
        $byDivision = [];

        foreach ($specs as $spec) {
            $byDivision[$spec['division'] ?? 'lainnya'][] = $this->scoreItem($spec, $data) + ['spec' => $spec];
        }

        $divisions = [];
        $forTotal = [];

        foreach ($byDivision as $key => $rows) {
            $score = $this->scorer->combineWeighted(array_map(
                fn($r) => ['score' => $r['score'], 'weight' => $r['spec']['weight'] ?? null],
                $rows
            ));

            $divisions[$key] = ['score' => $score, 'items' => $rows];
            $forTotal[] = ['score' => $score, 'weight' => $divisionWeights[$key] ?? null];
        }

        return [
            'divisions' => $divisions,
            'total'     => $this->scorer->combineWeighted($forTotal),
        ];
    }

    private function scoreItem(array $spec, array $data): array
    {
        $d = $data[$spec['field_id']] ?? [];
        $value = $d['value'] ?? null;
        $target = $d['target'] ?? null;
        $actual = $d['actual'] ?? null;
        $formula = $spec['formula'] ?? null;
        $direction = $spec['direction'] ?? 'higher_better';

        // green_count butuh data per cabang (dibuat di tahap AM).
        // collect_mode 'latest' di field form butuh penyimpanan nilai terakhir (tahap AM).
        // $unsupported = $formula === null
        //     || ($spec['rollup'] ?? 'self') === 'all'
        //     || $formula === 'green_count'
        $unsupported = $formula === null
            || $formula === 'green_count'
            || (($spec['input_source'] ?? 'form') === 'form' && ($spec['collect_mode'] ?? 'sum') === 'latest');

        if ($unsupported) {
            return ['score' => FieldScore::skipped(FieldScore::UNSUPPORTED), 'value' => $value, 'limit' => null];
        }

        if ($value === null) {
            return ['score' => FieldScore::skipped(FieldScore::NO_DATA), 'value' => null, 'limit' => null];
        }

        // Data naik dari banyak FO: dihitung per FO lalu digabung
        if (isset($d['rows']) && in_array($formula, ['ratio', 'cap_actual'], true)) {
            $score = $formula === 'cap_actual'
                ? $this->scorer->capActualPooled($d['rows'])
                : $this->scorer->ratioPooled($d['rows']);

            return ['score' => $score, 'value' => $value, 'limit' => $this->sumTargets($d['rows'])];
        }

        if ($formula === 'ratio') {
            return ['score' => $this->scorer->ratio($value, $target), 'value' => $value, 'limit' => $target];
        }

        if ($formula === 'cap_actual') {
            return ['score' => $this->scorer->capActual($value, $target, $actual), 'value' => $value, 'limit' => $target];
        }

        // threshold dan pass_fail
        [$limit, $baseMissing] = $this->resolveLimit($spec, $data, $target);

        if ($baseMissing) {
            return ['score' => FieldScore::skipped(FieldScore::NO_DATA), 'value' => $value, 'limit' => null];
        }

        $score = $formula === 'pass_fail'
            ? $this->scorer->passFail($value, $limit, $direction)
            : $this->scorer->threshold($value, $limit, $direction);

        return ['score' => $score, 'value' => $value, 'limit' => $limit];
    }

    /** @return array{0:?float,1:bool} [batas, pembanding_kosong] */
    private function resolveLimit(array $spec, array $data, ?float $uploaded): array
    {
        $limit = $spec['limit_value'] ?? null;

        if ($limit === null) {
            return [$uploaded, false]; // batas dari file upload (_ambang / _batas)
        }

        if (($spec['limit_mode'] ?? 'absolute') === 'percent_of') {
            $base = $data[$spec['limit_base_field_id'] ?? 0]['value'] ?? null;

            if ($base === null) {
                return [null, true];
            }

            return [$base * (float) $limit / 100, false];
        }

        return [(float) $limit, false];
    }

    private function sumTargets(array $rows): ?float
    {
        $targets = array_filter(array_column($rows, 'target'), fn($t) => $t !== null && $t > 0);

        return $targets ? (float) array_sum($targets) : null;
    }
}
