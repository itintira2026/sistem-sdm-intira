<?php

namespace App\Services\Scoring;

/** Menyusun penanda perpindahan cabang. Murni, tanpa database. */
final class BranchMovementAnalyzer
{
    /**
     * @param array<int,array{branch_id:int,count:int,first:string}> $branches
     * @param array<int,string> $names branch_id => nama cabang
     */
    public function foNote(array $branches, array $names): ?string
    {
        if (count($branches) < 2) {
            return null;
        }

        usort($branches, fn($a, $b) => strcmp($a['first'], $b['first']));

        $parts = array_map(
            fn($b) => ($names[$b['branch_id']] ?? "Cabang #{$b['branch_id']}") . " ({$b['count']} laporan)",
            $branches
        );

        return 'Melapor di ' . count($branches) . ' cabang: ' . implode(', ', $parts);
    }

    /**
     * @param array<int,int> $managedBranchIds cabang yang dipegang AM atau Korwil
     * @param array<int,int> $currentFoIds FO yang saat ini berada di cabang itu
     * @param array<int,array<int,mixed>> $reportsByFo [foId][branchId] => info laporan
     * @return array{in:int,out:int}
     */
    public function movement(array $managedBranchIds, array $currentFoIds, array $reportsByFo): array
    {
        $managed = array_flip($managedBranchIds);
        $current = array_flip($currentFoIds);
        $in = 0;
        $out = 0;

        foreach ($reportsByFo as $foId => $branches) {
            $inside = false;
            $outside = false;

            foreach (array_keys($branches) as $branchId) {
                if (isset($managed[$branchId])) {
                    $inside = true;
                } else {
                    $outside = true;
                }
            }

            if (isset($current[$foId]) && $outside) {
                $in++;
            }

            if (! isset($current[$foId]) && $inside) {
                $out++;
            }
        }

        return ['in' => $in, 'out' => $out];
    }

    /** @return array<int,string> */
    public function managerNotes(int $in, int $out): array
    {
        $notes = [];

        if ($in > 0) {
            $notes[] = "{$in} FO binaan juga melapor di cabang lain bulan ini";
        }

        if ($out > 0) {
            $notes[] = "{$out} FO sempat melapor di cabang yang dipegang tapi kini di cabang lain";
        }

        return $notes;
    }
}
