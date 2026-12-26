<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Str;

/** Download labels only; does not change workbook data or import rules. */
final class KpiTemplateFilename
{
    public static function make(string $role, array $divisions, string $scope, Carbon $month): string
    {
        $labels = [];
        foreach ($divisions as $division) {
            $label = trim((string) $division);
            $label = $label === '' ? 'Tanpa_Divisi' : (string) Str::of($label)->ascii()->replaceMatches('/[^A-Za-z0-9]+/', '_')->trim('_');
            $label = $label ?: 'Tanpa_Divisi';
            $labels[strtolower($label)] = $label;
        }
        $division = count($labels) > 1 ? 'Lintas_Divisi' : (reset($labels) ?: 'Tanpa_Divisi');
        $roleLabel = ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil', 'staff' => 'Staff', 'kadiv' => 'Kadiv'][$role] ?? 'Pengguna';
        $scopeLabel = $scope === 'branch' ? 'Per_Cabang' : 'Per_Orang';

        return "Template_KPI_Hasil_{$roleLabel}_{$division}_{$scopeLabel}_{$month->format('Y-m')}.xlsx";
    }
}
