<?php

namespace App\Support;

use App\Models\Division;
use App\Models\ReportCategory;

final class ReportFieldCategory
{
    public static function resolve(?int $categoryId, ?int $ownerId): ?int
    {
        if ($categoryId) {
            return $categoryId;
        }
        $division = $ownerId ? Division::find($ownerId) : null;
        if (! $division) {
            return null;
        }

        return ReportCategory::firstOrCreate(['code' => 'kpi_'.$division->code], [
            'name' => 'KPI '.$division->name, 'description' => 'Isian dan KPI divisi '.$division->name,
            'order' => 90, 'is_active' => true,
        ])->id;
    }
}
