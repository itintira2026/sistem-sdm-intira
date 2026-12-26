<?php

namespace Tests\Unit;

use App\Services\Daily\DailyReportScope;
use PHPUnit\Framework\TestCase;

class DailyReportScopeTest extends TestCase
{
    private DailyReportScope $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = new DailyReportScope([
            'superadmin',
            'owner',
            'ketua',
            'direktur_utama',
            'direktur_bisnis',
            'direktur_operasional',
        ]);
    }

    public function test_diri_sendiri_selalu_boleh(): void
    {
        $this->assertTrue($this->s->canViewPerson(['staff'], 6, true, 'staff', 6));
        $this->assertTrue($this->s->canViewPerson(['kadiv'], 6, true, 'kadiv', 6));
    }

    public function test_pimpinan_melihat_semua(): void
    {
        $this->assertTrue($this->s->canViewPerson(['direktur_bisnis'], null, false, 'staff', 6));
        $this->assertTrue($this->s->canViewPerson(['superadmin'], null, false, 'kadiv', 6));
    }

    public function test_kadiv_melihat_staf_divisinya(): void
    {
        $this->assertTrue($this->s->canViewPerson(['finance', 'kadiv'], 6, false, 'staff', 6));
    }

    public function test_kadiv_tidak_melihat_staf_divisi_lain(): void
    {
        $this->assertFalse($this->s->canViewPerson(['kadiv'], 6, false, 'staff', 7));
    }

    public function test_kadiv_tanpa_divisi_tidak_melihat(): void
    {
        $this->assertFalse($this->s->canViewPerson(['kadiv'], null, false, 'staff', null));
    }

    public function test_kadiv_tidak_melihat_kadiv_lain(): void
    {
        $this->assertFalse($this->s->canViewPerson(['kadiv'], 6, false, 'kadiv', 6));
    }

    public function test_staf_tidak_melihat_staf_lain(): void
    {
        $this->assertFalse($this->s->canViewPerson(['staff'], 6, false, 'staff', 6));
    }

    public function test_staff_kadiv_dan_marketing_bukan_pimpinan(): void
    {
        $this->assertFalse($this->s->isFull(['marketing', 'staff', 'kadiv']));
        $this->assertTrue($this->s->isFull(['owner']));
    }
}
