<?php

namespace App\Services;

use App\Models\ReportField;
use App\Models\ReportTarget;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\Daily\DailyValueAggregator;
use Illuminate\Support\Collection;

class KpiDataLoader
{
    /**
     * Nilai mentah per user per field untuk satu bulan.
     *  - field 'upload': value = nilai yang diupload Kadiv (kolom actual)
     *  - field 'form'  : value = jumlah laporan APPROVED di bulan itu,
     *                    realisasi (cap_actual) dari kolom actual
     *
     * @param array<int,int> $userIds
     * @param array<int,int> $fieldIds
     * @return array<int,array<int,array{value:?float,target:?float,actual:?float}>> [userId][fieldId]
     */
    public function forUsers(array $userIds, Carbon $month, array $fieldIds, array $modes = []): array
    {
        if (empty($userIds) || empty($fieldIds)) {
            return [];
        }

        $fields = ReportField::whereIn('id', $fieldIds)->get()->keyBy('id');

        $targets = ReportTarget::where('period_month', $month->toDateString())
            ->where('subject_type', 'user')
            ->whereIn('subject_id', $userIds)
            ->whereIn('field_id', $fieldIds)
            ->get()
            ->groupBy('subject_id');

        $formFieldIds = $fields->filter(fn($f) => $f->input_source === 'form')->keys()->all();
        $sums = [];

        if ($formFieldIds) {
            $rows = DB::table('daily_report_fo_details as d')
                ->join('daily_report_fo as r', 'r.id', '=', 'd.daily_report_fo_id')
                ->whereIn('r.user_id', $userIds)
                ->whereBetween('r.tanggal', [
                    $month->copy()->startOfMonth()->toDateString(),
                    $month->copy()->endOfMonth()->toDateString(),
                ])
                ->where('r.validation_status', 'approved')
                ->whereIn('d.field_id', $formFieldIds)
                ->selectRaw('r.user_id, d.field_id, SUM(d.value_number) as total')
                ->groupBy('r.user_id', 'd.field_id')
                ->get();

            foreach ($rows as $row) {
                $sums[$row->user_id][$row->field_id] = (float) $row->total;
            }
        }

        $dailyFields = $fields->filter(fn($f) => $f->input_source === 'daily');
        $daily = $dailyFields->isNotEmpty() ? $this->dailyValues($userIds, $month, $dailyFields, $modes) : [];

        $result = [];

        foreach ($userIds as $userId) {
            $byField = ($targets->get($userId) ?? collect())->keyBy('field_id');

            foreach ($fields as $fieldId => $field) {
                $t = $byField->get($fieldId);
                $isUpload = $field->input_source === 'upload';
                $actual = $t && $t->actual !== null ? (float) $t->actual : null;


                $isDaily = $field->input_source === 'daily';

                $result[$userId][$fieldId] = [
                    'value'  => $isUpload ? $actual : ($isDaily ? ($daily[$userId][$fieldId] ?? null) : ($sums[$userId][$fieldId] ?? 0.0)),
                    'target' => $t && $t->target !== null ? (float) $t->target : null,
                    'actual' => $isUpload ? null : $actual,
                ];
            }
        }

        return $result;
    }
    /** @return array<int,array<int,float>> [userId][fieldId] */
    private function dailyValues(array $userIds, Carbon $month, Collection $fields, array $modes): array
    {
        $rows = DB::table('role_daily_report_entries as e')
            ->join('role_daily_reports as r', 'r.id', '=', 'e.role_daily_report_id')
            ->whereIn('r.user_id', $userIds)
            ->whereBetween('r.report_date', [
                $month->copy()->startOfMonth()->toDateString(),
                $month->copy()->endOfMonth()->toDateString(),
            ])
            ->whereIn('e.field_id', $fields->keys()->all())
            ->get(['r.user_id', 'r.report_date', 'e.field_id', 'e.value_number', 'e.value_boolean'])
            ->map(fn($r) => [
                'user_id'  => (int) $r->user_id,
                'date'     => substr((string) $r->report_date, 0, 10),
                'field_id' => (int) $r->field_id,
                'number'   => $r->value_number !== null ? (float) $r->value_number : null,
                'boolean'  => $r->value_boolean !== null ? (bool) $r->value_boolean : null,
            ])
            ->all();

        $types = $fields->map(fn($f) => $f->input_type)->all();
        $resolved = [];

        foreach ($fields as $id => $f) {
            $resolved[$id] = $modes[$id] ?? $f->collect_mode ?? 'sum';
        }

        return (new DailyValueAggregator())->aggregate($rows, $types, $resolved);
    }
}
