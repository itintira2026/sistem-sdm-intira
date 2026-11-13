<?php

namespace App\Services;

use App\Models\Division;
use App\Models\ReportField;
use App\Models\ReportTemplateItem;
use App\Models\User;
use App\Services\Template\FieldOwnership;
use Carbon\Carbon;

class ReportTemplateService
{
    /** Parse 'Y-m' jadi tanggal 1 bulan itu. Salah format = bulan berjalan. */
    public function month(?string $value): Carbon
    {
        try {
            return Carbon::createFromFormat('!Y-m', $value ?: now()->format('Y-m'))->startOfMonth();
        } catch (\Throwable $e) {
            return now()->startOfMonth();
        }
    }

    /** Divisi penilaian sebuah field: score_division master, lalu kategori. */
    // public function fieldDivision(ReportField $field): ?string
    // {
    //     if ($field->score_division) {
    //         return $field->score_division;
    //     }

    //     return config('daily_report_fo.category_division.' . ($field->category?->code ?? '')) ?: null;
    // }
    private ?FieldOwnership $ownership = null;

    private function ownership(): FieldOwnership
    {
        return $this->ownership ??= new FieldOwnership(
            Division::pluck('code', 'id')->all(),
            config('daily_report_fo.division_aliases', []),
            array_keys(config('daily_report_fo.score_divisions', [])),
            config('daily_report_fo.category_division', [])
        );
    }

    public function fieldDivision(ReportField $field): ?string
    {
        return $this->ownership()->scoringDivision(
            $field->score_division,
            $field->owner_division_id ? (int) $field->owner_division_id : null,
            $field->category?->code
        );
    }

    /** Boleh disusun di template role (FO, AM, Korwil) bagian divisi ini? */
    public function belongsToDivision(ReportField $field, string $divisionKey): bool
    {
        return $this->ownership()->listedInTemplate(
            $field->score_division,
            $field->owner_division_id ? (int) $field->owner_division_id : null,
            $field->category?->code,
            $divisionKey
        );
    }

    public function itemDivision(ReportTemplateItem $item): ?string
    {
        return $item->score_division ?: $this->fieldDivision($item->field);
    }

    /** Kunci divisi penilaian milik Kadiv (null kalau divisinya tidak punya bagian). */
    public function kadivDivisionKey(User $user): ?string
    {
        return $this->divisionKeyFor($user);
    }

    /** Kunci divisi penilaian milik user (dengan alias), atau null kalau divisinya tidak punya bagian. */
    public function divisionKeyFor(User $user): ?string
    {
        $code = $user->division?->code;
        $code = $code ? (config("daily_report_fo.division_aliases.{$code}") ?? $code) : null;

        return $code && array_key_exists($code, config('daily_report_fo.score_divisions', []))
            ? $code
            : null;
    }

    /** Bulan lalu hanya boleh disusun superadmin. */
    public function isMonthEditable(User $user, Carbon $month): bool
    {
        return $user->hasRole('superadmin') || $month->gte(now()->startOfMonth());
    }
}
