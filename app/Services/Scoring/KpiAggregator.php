<?php

namespace App\Services\Scoring;

/** Menjumlahkan nilai mentah FO untuk satu AM atau Korwil. Murni hitungan. */
final class KpiAggregator
{
    /**
     * @param array<int,int> $foIds
     * @param array<int,array<int,array>> $dataByFo [foId][fieldId] => ['value','target','actual']
     * @param array<int,int> $fieldIds
     * @return array<int,array{value:?float,target:null,actual:null,covered:int,total:int,rows:array}>
     */
    public function sum(array $foIds, array $dataByFo, array $fieldIds): array
    {
        $result = [];

        foreach ($fieldIds as $fieldId) {
            $total = null;
            $covered = 0;
            $rows = [];

            foreach ($foIds as $foId) {
                $entry = $dataByFo[$foId][$fieldId] ?? null;
                $v = $entry['value'] ?? null;

                if ($v === null) {
                    continue;
                }

                $total = ($total ?? 0.0) + (float) $v;
                $covered++;

                // rincian per FO, dipakai rumus rasio dan batasi-realisasi
                $rows[] = [
                    'value'  => (float) $v,
                    'target' => $entry['target'] ?? null,
                    'actual' => $entry['actual'] ?? null,
                ];
            }

            $result[$fieldId] = [
                'value'   => $total,
                'target'  => null,
                'actual'  => null,
                'covered' => $covered,
                'total'   => count($foIds),
                'rows'    => $rows,
            ];
        }

        return $result;
    }
}
