<?php

namespace App\Services\Daily;

/** Mengubah isian laporan harian jadi satu nilai per orang per field. Murni, tanpa database. */
final class DailyValueAggregator
{
    /**
     * @param array<int,array{user_id:int,date:string,field_id:int,number:?float,boolean:?bool}> $rows
     * @param array<int,string> $types field_id => input_type (number|checkbox)
     * @param array<int,string> $modes field_id => sum|latest
     * @return array<int,array<int,float>> [userId][fieldId] => nilai
     */
    public function aggregate(array $rows, array $types, array $modes): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $groups[$row['user_id']][$row['field_id']][] = $row;
        }

        $out = [];

        foreach ($groups as $userId => $byField) {
            foreach ($byField as $fieldId => $entries) {
                if (($types[$fieldId] ?? 'number') === 'checkbox') {
                    $days = [];

                    foreach ($entries as $e) {
                        if ($e['boolean']) {
                            $days[$e['date']] = true;
                        }
                    }

                    $out[$userId][$fieldId] = (float) count($days);
                    continue;
                }

                $numeric = array_values(array_filter($entries, fn($e) => $e['number'] !== null));

                if (empty($numeric)) {
                    continue;
                }

                if (($modes[$fieldId] ?? 'sum') === 'latest') {
                    usort($numeric, fn($a, $b) => strcmp($a['date'], $b['date']));
                    $last = end($numeric);
                    $out[$userId][$fieldId] = (float) $last['number'];
                } else {
                    $out[$userId][$fieldId] = (float) array_sum(array_column($numeric, 'number'));
                }
            }
        }

        return $out;
    }
}
