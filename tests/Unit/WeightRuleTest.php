<?php

namespace Tests\Unit;

use App\Services\Template\WeightRule;
use PHPUnit\Framework\TestCase;

class WeightRuleTest extends TestCase
{
    private WeightRule $r;

    protected function setUp(): void
    {
        parent::setUp();
        $this->r = new WeightRule();
    }

    public function test_tanpa_item_atau_tanpa_bobot_lolos(): void
    {
        $this->assertNull($this->r->check([]));
        $this->assertNull($this->r->check([null, null]));
    }

    public function test_sebagian_berbobot_ditolak(): void
    {
        $this->assertStringContainsString('Sebagian', $this->r->check([50.0, null]));
    }

    public function test_total_harus_seratus(): void
    {
        $this->assertNull($this->r->check([30.0, 30.0, 30.0, 10.0]));
        $this->assertSame('Total bobot KPI harus 100%. Sekarang 90%.', $this->r->check([30.0, 30.0, 30.0]));
        $this->assertSame('Total bobot KPI harus 100%. Sekarang 110%.', $this->r->check([60.0, 50.0]));
    }

    public function test_pecahan_yang_berjumlah_seratus_lolos(): void
    {
        $this->assertNull($this->r->check([33.33, 33.33, 33.34]));
    }
}
