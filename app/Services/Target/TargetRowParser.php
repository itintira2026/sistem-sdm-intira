<?php

namespace App\Services\Target;

/** Membaca nilai satu baris file target. Murni, tanpa database. */
final class TargetRowParser
{
    private const YES = ['ya', 'y', '1', 'true'];
    private const NO = ['tidak', 't', '0', 'false'];

    /**
     * @param array<string,mixed> $values header => nilai mentah (hanya sel yang terisi)
     * @param array<string,array{field_id:int,attr:string,kind:string}> $allowed kolom yang berlaku untuk orang ini
     * @return array{0:array<int,array<string,float|int>>,1:array<int,string>} [atribut per field, pesan error]
     */
    public function parse(array $values, array $allowed): array
    {
        $attrs = [];
        $errors = [];

        foreach ($values as $header => $raw) {
            $col = $allowed[$header] ?? null;

            if ($col === null) {
                $errors[] = "{$header}: kolom ini tidak berlaku untuk orang ini.";
                continue;
            }

            if ($col['kind'] === 'yesno') {
                $v = strtolower(trim((string) $raw));

                if (in_array($v, self::YES, true)) {
                    $parsed = 1;
                } elseif (in_array($v, self::NO, true)) {
                    $parsed = 0;
                } else {
                    $errors[] = "{$header}: isi 'ya' atau 'tidak'.";
                    continue;
                }
            } else {
                if (! is_numeric($raw) || (float) $raw < 0) {
                    $errors[] = "{$header}: harus angka 0 atau lebih, tanpa titik/koma ribuan dan tanpa tanda %.";
                    continue;
                }

                $parsed = (float) $raw;
            }

            $attrs[$col['field_id']][$col['attr']] = $parsed;
        }

        return [$attrs, $errors];
    }
}
