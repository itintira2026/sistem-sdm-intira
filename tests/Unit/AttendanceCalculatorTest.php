<?php

namespace Tests\Unit;

use App\Services\Daily\AttendanceCalculator;
use PHPUnit\Framework\TestCase;

class AttendanceCalculatorTest extends TestCase
{
    private AttendanceCalculator $c;

    private array $workdays = ['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = new AttendanceCalculator();
    }

    public function test_hanya_hari_kerja_yang_sudah_lewat_dihitung(): void
    {
        $r = $this->c->compute($this->workdays, ['2026-11-02', '2026-11-03'], '2026-11-04');

        $this->assertSame(2, $r['done']);
        $this->assertSame(3, $r['total']);
        $this->assertEqualsWithDelta(0.6667, $r['ratio'], 0.0001);
    }

    public function test_laporan_di_hari_libur_tidak_dihitung(): void
    {
        $r = $this->c->compute($this->workdays, ['2026-11-01', '2026-11-02'], '2026-11-03');

        $this->assertSame(1, $r['done']);
        $this->assertSame(2, $r['total']);
    }

    public function test_laporan_di_hari_kerja_yang_belum_tiba_tidak_dihitung(): void
    {
        $r = $this->c->compute($this->workdays, ['2026-11-02', '2026-11-06'], '2026-11-03');

        $this->assertSame(1, $r['done']);
        $this->assertSame(2, $r['total']);
    }

    public function test_tanpa_hari_kerja_hasilnya_null(): void
    {
        $r = $this->c->compute([], ['2026-11-02'], '2026-11-03');

        $this->assertSame(0, $r['total']);
        $this->assertNull($r['ratio']);
    }

    public function test_semua_hari_terisi_sepuluh_persen_penuh(): void
    {
        $r = $this->c->compute($this->workdays, $this->workdays, '2026-11-06');

        $this->assertSame(5, $r['done']);
        $this->assertSame(1.0, $r['ratio']);
    }
    public function test_bentuk_entri_untuk_mesin_skor(): void
    {
        $r = $this->c->compute($this->workdays, ['2026-11-02', '2026-11-03'], '2026-11-04');

        $this->assertSame(['value' => 2.0, 'target' => 3.0, 'actual' => null], $this->c->toEntry($r));
    }

    public function test_tanpa_hari_kerja_target_null(): void
    {
        $e = $this->c->toEntry($this->c->compute([], ['2026-11-02'], '2026-11-03'));

        $this->assertSame(0.0, $e['value']);
        $this->assertNull($e['target']);
    }
}
