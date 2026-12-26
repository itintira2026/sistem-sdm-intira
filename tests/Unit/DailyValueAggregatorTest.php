<?php

namespace Tests\Unit;

use App\Services\Daily\DailyValueAggregator;
use PHPUnit\Framework\TestCase;

class DailyValueAggregatorTest extends TestCase
{
    private DailyValueAggregator $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = new DailyValueAggregator();
    }

    private function row(int $user, string $date, int $field, ?float $number = null, ?bool $boolean = null): array
    {
        return ['user_id' => $user, 'date' => $date, 'field_id' => $field, 'number' => $number, 'boolean' => $boolean];
    }

    public function test_angka_dijumlah(): void
    {
        $rows = [$this->row(1, '2026-11-02', 10, 5), $this->row(1, '2026-11-03', 10, 7)];

        $r = $this->a->aggregate($rows, [10 => 'number'], [10 => 'sum']);

        $this->assertSame(12.0, $r[1][10]);
    }

    public function test_nilai_terakhir_memakai_tanggal_terbaru_bukan_urutan_masuk(): void
    {
        $rows = [
            $this->row(1, '2026-11-03', 10, 5),
            $this->row(1, '2026-11-10', 10, 9),
            $this->row(1, '2026-11-05', 10, 7),
        ];

        $r = $this->a->aggregate($rows, [10 => 'number'], [10 => 'latest']);

        $this->assertSame(9.0, $r[1][10]);
    }

    public function test_checkbox_dihitung_hari_tercentang(): void
    {
        $rows = [
            $this->row(1, '2026-11-02', 11, null, true),
            $this->row(1, '2026-11-03', 11, null, false),
            $this->row(1, '2026-11-04', 11, null, true),
            $this->row(1, '2026-11-04', 11, null, true), // tanggal sama dihitung sekali
        ];

        $r = $this->a->aggregate($rows, [11 => 'checkbox'], [11 => 'sum']);

        $this->assertSame(2.0, $r[1][11]);
    }

    public function test_checkbox_tanpa_centang_bernilai_nol_bukan_kosong(): void
    {
        $r = $this->a->aggregate([$this->row(1, '2026-11-02', 11, null, false)], [11 => 'checkbox'], []);

        $this->assertSame(0.0, $r[1][11]);
    }

    public function test_tanpa_isian_angka_tidak_ada_nilai_dan_dipisah_per_user(): void
    {
        $rows = [
            $this->row(1, '2026-11-02', 10, null),
            $this->row(2, '2026-11-02', 10, 4),
        ];

        $r = $this->a->aggregate($rows, [10 => 'number'], [10 => 'sum']);

        $this->assertArrayNotHasKey(1, $r);
        $this->assertSame(4.0, $r[2][10]);
    }
}
