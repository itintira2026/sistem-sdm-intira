<?php

namespace Tests\Unit;

use App\Support\KpiTemplateFilename;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class KpiTemplateFilenameTest extends TestCase
{
    public function test_role_and_scope_are_readable_and_month_is_unambiguous(): void
    {
        $month = Carbon::parse('2026-11-01');
        $this->assertSame('Template_KPI_Hasil_AM_Operasional_Per_Cabang_2026-11.xlsx', KpiTemplateFilename::make('manager', ['Operasional'], 'branch', $month));
        $this->assertSame('Template_KPI_Hasil_FO_Finance_Per_Orang_2026-11.xlsx', KpiTemplateFilename::make('fo', ['Finance'], 'user', $month));
        $this->assertSame('Template_KPI_Hasil_Staff_HR_Per_Orang_2026-11.xlsx', KpiTemplateFilename::make('staff', ['HR', 'HR'], 'user', $month));
    }

    public function test_multi_division_and_missing_division_names_match_export_scope(): void
    {
        $month = Carbon::parse('2026-12-01');
        $this->assertSame('Template_KPI_Hasil_Kadiv_Lintas_Divisi_Per_Orang_2026-12.xlsx', KpiTemplateFilename::make('kadiv', ['Finance', 'HR'], 'user', $month));
        $this->assertSame('Template_KPI_Hasil_Staff_Tanpa_Divisi_Per_Orang_2026-12.xlsx', KpiTemplateFilename::make('staff', [null], 'user', $month));
        $this->assertStringContainsString('_Lintas_Divisi_', KpiTemplateFilename::make('staff', ['Finance', null], 'user', $month));
    }

    public function test_names_are_safe_for_downloads_and_duplicate_labels_are_merged(): void
    {
        $name = KpiTemplateFilename::make('fo', ['../Finance / Ops:*?'], 'user', Carbon::parse('2026-11-01'));
        $this->assertSame('Template_KPI_Hasil_FO_Finance_Ops_Per_Orang_2026-11.xlsx', $name);
        $this->assertStringNotContainsString('Lintas', KpiTemplateFilename::make('fo', ['Finance', 'finance'], 'user', Carbon::parse('2026-11-01')));
    }
}
