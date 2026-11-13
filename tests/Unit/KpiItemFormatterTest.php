<?php

namespace Tests\Unit;

use App\Services\Scoring\FieldScore;
use App\Services\Scoring\KpiItemFormatter;
use PHPUnit\Framework\TestCase;

class KpiItemFormatterTest extends TestCase
{
    private KpiItemFormatter $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->f = new KpiItemFormatter();
    }

    private function item(FieldScore $score, string $formula, ?float $weight): array
    {
        return ['score' => $score, 'spec' => ['formula' => $formula, 'weight' => $weight]];
    }

    public function test_pass_fail_lulus(): void
    {
        $r = $this->f->item($this->item(new FieldScore(1.0), 'pass_fail', 30));

        $this->assertSame('LULUS', $r['label']);
        $this->assertSame('green', $r['tone']);
        $this->assertSame(30.0, $r['points']);
    }

    public function test_pass_fail_gagal(): void
    {
        $r = $this->f->item($this->item(new FieldScore(0.0), 'pass_fail', 30));

        $this->assertSame('GAGAL', $r['label']);
        $this->assertSame('red', $r['tone']);
        $this->assertSame(0.0, $r['points']);
    }

    public function test_rasio_menampilkan_persen_dan_poin(): void
    {
        $r = $this->f->item($this->item(new FieldScore(0.84), 'ratio', 10));

        $this->assertSame('84%', $r['label']);
        $this->assertSame('yellow', $r['tone']);
        $this->assertSame(8.4, $r['points']);
    }

    public function test_tanpa_bobot_tidak_ada_poin(): void
    {
        $r = $this->f->item($this->item(new FieldScore(0.5), 'ratio', null));

        $this->assertNull($r['points']);
    }

    public function test_item_tidak_bisa_dinilai(): void
    {
        $r = $this->f->item($this->item(FieldScore::skipped(FieldScore::NO_TARGET), 'ratio', 10));

        $this->assertSame('Belum ada target', $r['label']);
        $this->assertSame('gray', $r['tone']);
        $this->assertNull($r['points']);
        $this->assertFalse($r['scored']);
    }

    public function test_total(): void
    {
        $this->assertSame('68.4%', $this->f->total(new FieldScore(0.684))['label']);
        $this->assertSame('Belum ada data', $this->f->total(FieldScore::skipped(FieldScore::NO_DATA))['label']);
    }

    public function test_jumlah_item_yang_dikeluarkan(): void
    {
        $divisions = [
            'operasional' => ['items' => [
                $this->item(new FieldScore(1.0), 'pass_fail', 30),
                $this->item(FieldScore::skipped(FieldScore::NO_DATA), 'ratio', 10),
            ]],
            'bisnis' => ['items' => [
                $this->item(FieldScore::skipped(FieldScore::NO_TARGET), 'cap_actual', null),
            ]],
        ];

        $this->assertSame(2, $this->f->excludedCount($divisions));
    }
}
