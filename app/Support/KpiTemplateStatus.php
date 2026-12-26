<?php

namespace App\Support;

use App\Models\ReportTemplateItem;
use App\Services\Template\WeightRule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class KpiTemplateStatus
{
    public static function counts(int $draft, int $active): array
    {
        return match (true) {
            $draft > 0 && $active > 0 => ['label' => 'Aktif dengan tambahan draf', 'tone' => 'warning', 'description' => 'Indikator aktif tetap dihitung. Tambahan draf belum digunakan dalam penilaian.'],
            $draft > 0 => ['label' => 'Draf — belum aktif', 'tone' => 'warning', 'description' => 'Draf sudah tersimpan, tetapi belum digunakan dalam penilaian.'],
            $active > 0 => ['label' => 'Aktif', 'tone' => 'success', 'description' => 'Indikator aktif digunakan dalam penilaian.'],
            default => ['label' => 'Belum disusun', 'tone' => 'neutral', 'description' => 'Belum ada indikator dalam template bulan ini.'],
        };
    }

    public static function forPeople(Collection $people, Carbon $month): array
    {
        $items = ReportTemplateItem::whereIn('subject_key', $people->map(fn ($p) => 'user:'.$p->id))->forMonth($month)->get()->groupBy('subject_key');

        return $people->mapWithKeys(function ($person) use ($items) {
            $rows = $items->get('user:'.$person->id, collect());

            return [$person->id => self::counts($rows->whereNull('activated_at')->count(), $rows->whereNotNull('activated_at')->count())];
        })->all();
    }

    public static function feedback(Collection $items, ?float $taskPercent): array
    {
        $draft = $items->whereNull('activated_at')->count();
        $active = $items->whereNotNull('activated_at')->count();
        $weights = $items->where('is_kpi', true)->pluck('weight')->all();
        $budget = $taskPercent === null ? 100 : 100 - $taskPercent;
        $total = (float) array_sum($weights);
        $missing = in_array(null, $weights, true);
        $invalid = $taskPercent === null ? (new WeightRule)->check($weights) !== null : ($missing || abs($total - $budget) > 0.000001);
        $state = self::counts($draft, $active);
        $result = ['success' => ($draft ? 'Draf template tersimpan. ' : 'Template tersimpan. ').$state['description']];
        if ($invalid) {
            $format = fn ($n) => number_format($n, 2, ',', '.');
            $difference = $budget - $total;
            $detail = $missing ? 'Masih ada indikator KPI yang bobotnya kosong. ' : '';
            $detail .= 'Bobot '.$format($total).'% dari porsi Hasil '.$format($budget).'%. ';
            if (abs($difference) > 0.000001) {
                $detail .= ($difference > 0 ? 'Masih kurang ' : 'Kelebihan ').$format(abs($difference)).'%. ';
            }
            $result['warning'] = $detail.'Draf tetap tersimpan; lengkapi sebelum diaktifkan.';
        } elseif ($draft) {
            $result['success'] .= ' Bobot sudah sesuai aturan periode ini. Klik Aktifkan Draf agar draf digunakan dalam penilaian.';
        }

        return $result;
    }
}
