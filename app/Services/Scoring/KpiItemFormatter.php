<?php

namespace App\Services\Scoring;

/** Mengubah hasil skor jadi label, warna, dan poin untuk tampilan. Murni, tanpa database. */
final class KpiItemFormatter
{
    private const STATUS_LABELS = [
        FieldScore::NO_TARGET   => 'Belum ada target',
        FieldScore::NO_ACTUAL   => 'Belum ada realisasi',
        FieldScore::NO_DATA     => 'Belum ada data',
        FieldScore::UNSUPPORTED => 'Belum didukung',
    ];

    /**
     * @param array{score:FieldScore,spec:array} $item
     * @return array{label:string,tone:string,percent:?float,points:?float,scored:bool}
     */
    public function item(array $item): array
    {
        /** @var FieldScore $score */
        $score = $item['score'];
        $spec = $item['spec'];

        if (! $score->isScored()) {
            return [
                'label'   => $this->statusLabel($score),
                'tone'    => 'gray',
                'percent' => null,
                'points'  => null,
                'scored'  => false,
            ];
        }

        $weight = $spec['weight'] ?? null;
        $label = ($spec['formula'] ?? null) === 'pass_fail'
            ? ($score->score >= 1 ? 'LULUS' : 'GAGAL')
            : $score->percent(1) . '%';

        return [
            'label'   => $label,
            'tone'    => $this->tone($score),
            'percent' => $score->percent(1),
            'points'  => $weight !== null ? round($score->score * $weight, 1) : null,
            'scored'  => true,
        ];
    }

    /** @return array{label:string,tone:string,percent:?float,scored:bool} */
    public function total(FieldScore $score): array
    {
        if (! $score->isScored()) {
            return ['label' => $this->statusLabel($score), 'tone' => 'gray', 'percent' => null, 'scored' => false];
        }

        return [
            'label'   => $score->percent(1) . '%',
            'tone'    => $this->tone($score),
            'percent' => $score->percent(1),
            'scored'  => true,
        ];
    }

    /**
     * Jumlah item yang tidak ikut dihitung.
     *
     * @param array<string,array{items:array}> $divisions
     */
    public function excludedCount(array $divisions): int
    {
        $count = 0;

        foreach ($divisions as $division) {
            foreach ($division['items'] as $item) {
                if (! $item['score']->isScored()) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function statusLabel(FieldScore $score): string
    {
        return self::STATUS_LABELS[$score->status] ?? $score->status;
    }

    private function tone(FieldScore $score): string
    {
        if ($score->score >= 1 - 1e-9) {
            return 'green';
        }

        return $score->score > 0 ? 'yellow' : 'red';
    }
}
