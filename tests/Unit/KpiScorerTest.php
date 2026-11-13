<?php

namespace Tests\Unit;

use App\Services\Scoring\FieldScore;
use App\Services\Scoring\KpiScorer;
use PHPUnit\Framework\TestCase;

class KpiScorerTest extends TestCase
{
    private KpiScorer $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = new KpiScorer();
    }

    private function row(float $value, ?float $target, ?float $actual): array
    {
        return ['value' => $value, 'target' => $target, 'actual' => $actual];
    }

    private function lim(float $value, ?float $limit): array
    {
        return ['value' => $value, 'limit' => $limit];
    }

    private function g(bool $green, bool $eligible): array
    {
        return ['green' => $green, 'eligible' => $eligible];
    }

    // ---------------------------------------------------------
    // FO: Budi
    // ---------------------------------------------------------

    public function test_budi_hari_3_sudah_approved_dibatasi_realisasi(): void
    {
        $f = $this->s->capActual(3_100_000, 3_000_000, 2_400_000);
        $this->assertEqualsWithDelta(0.80, $f->score, 0.0001);
    }

    public function test_budi_hari_3_belum_approved(): void
    {
        $f = $this->s->capActual(2_200_000, 3_000_000, 2_400_000);
        $this->assertEqualsWithDelta(0.7333, $f->score, 0.0001);
    }

    public function test_input_lebih_kecil_dari_realisasi_memakai_input(): void
    {
        // realisasi 10 jt, input 8 jt, target 10 jt -> 8 jt yang dihitung
        $f = $this->s->capActual(8_000_000, 10_000_000, 10_000_000);
        $this->assertEqualsWithDelta(0.80, $f->score, 0.0001);

        // input 12 jt, realisasi 10 jt -> 10 jt yang dihitung
        $f = $this->s->capActual(12_000_000, 10_000_000, 10_000_000);
        $this->assertEqualsWithDelta(1.0, $f->score, 0.0001);
    }

    public function test_rasio_dibatasi_100_persen(): void
    {
        $this->assertEqualsWithDelta(1.0, $this->s->ratio(7, 6)->score, 0.0001);
        $this->assertEqualsWithDelta(0.75, $this->s->ratio(3, 4)->score, 0.0001);
    }

    public function test_target_kosong_atau_nol_tidak_bisa_dinilai(): void
    {
        $this->assertNull($this->s->ratio(5, null)->score);
        $this->assertSame(FieldScore::NO_TARGET, $this->s->ratio(5, 0)->status);
        $this->assertSame(FieldScore::NO_ACTUAL, $this->s->capActual(5, 10, null)->status);
    }

    // ---------------------------------------------------------
    // Ambang
    // ---------------------------------------------------------

    public function test_ambang_lower_better(): void
    {
        $this->assertEqualsWithDelta(1.0, $this->s->threshold(900_000, 1_000_000)->score, 0.0001);
        $this->assertEqualsWithDelta(1.0, $this->s->threshold(1_000_000, 1_000_000)->score, 0.0001);
        $this->assertEqualsWithDelta(0.8, $this->s->threshold(1_200_000, 1_000_000)->score, 0.0001);
        $this->assertEqualsWithDelta(0.5, $this->s->threshold(1_500_000, 1_000_000)->score, 0.0001);
        $this->assertEqualsWithDelta(0.0, $this->s->threshold(2_000_000, 1_000_000)->score, 0.0001);
        $this->assertEqualsWithDelta(0.0, $this->s->threshold(3_000_000, 1_000_000)->score, 0.0001);
    }

    public function test_ambang_nol_lower_better(): void
    {
        $this->assertEqualsWithDelta(1.0, $this->s->threshold(0, 0)->score, 0.0001);
        $this->assertEqualsWithDelta(0.0, $this->s->threshold(2, 0)->score, 0.0001);
    }

    public function test_ambang_higher_better(): void
    {
        $this->assertEqualsWithDelta(1.0, $this->s->threshold(12, 10, 'higher_better')->score, 0.0001);
        $this->assertEqualsWithDelta(0.8, $this->s->threshold(8, 10, 'higher_better')->score, 0.0001);
    }

    // ---------------------------------------------------------
    // Gabungan
    // ---------------------------------------------------------

    public function test_combine_mengeluarkan_yang_tidak_bisa_dinilai(): void
    {
        $r = $this->s->combine([new FieldScore(0.8), FieldScore::skipped(FieldScore::NO_TARGET)]);

        $this->assertEqualsWithDelta(0.8, $r->score, 0.0001);
        $this->assertSame(1, $r->used);
        $this->assertSame(1, $r->skipped);
    }

    public function test_combine_kosong_tidak_bisa_dinilai(): void
    {
        $this->assertNull($this->s->combine([])->score);
    }

    // ---------------------------------------------------------
    // AM: Sari, 4 cabang (Bandung, Cimahi, Garut, Lembang)
    // ---------------------------------------------------------

    private function sariRevenue(): array
    {
        return [
            $this->row(26_500_000, 27_000_000, 26_500_000),
            $this->row(21_000_000, 20_000_000, 21_000_000),
            $this->row(7_000_000, 10_000_000, 6_000_000),   // dibatasi 6 jt
            $this->row(12_000_000, 15_000_000, 12_000_000),
        ];
    }

    private function sariGreen(): array
    {
        return [
            $this->g(false, true),   // Bandung
            $this->g(true, true),    // Cimahi
            $this->g(false, false),  // Garut: bukan target hijau
            $this->g(true, true),    // Lembang
        ];
    }

    private function sariGradeC(): array
    {
        return [$this->lim(8, 10), $this->lim(12, 10), $this->lim(5, 10), $this->lim(9, 10)];
    }

    private function sariLelang(): array
    {
        return [$this->lim(12, 15), $this->lim(10, 15), $this->lim(20, 15), $this->lim(18, 15)];
    }

    private function sariPengeluaran(): array
    {
        return [
            $this->lim(900_000, 1_000_000),
            $this->lim(1_200_000, 1_000_000),
            $this->lim(700_000, 1_000_000),
            $this->lim(1_000_000, 1_000_000),
        ];
    }

    public function test_sari_nilai_akhir_88_2(): void
    {
        $revenue = $this->s->capActualPooled($this->sariRevenue());
        $green = $this->s->greenCount($this->sariGreen());
        $bisnis = $this->s->combine([$revenue, $green]);

        $this->assertEqualsWithDelta(0.9097, $revenue->score, 0.0001);
        $this->assertEqualsWithDelta(0.6667, $green->score, 0.0001);
        $this->assertEqualsWithDelta(0.7882, $bisnis->score, 0.0001);

        $gradeC = $this->s->thresholdBranches($this->sariGradeC());
        $lelang = $this->s->thresholdBranches($this->sariLelang());
        $operasional = $this->s->combine([$gradeC, $lelang]);

        $this->assertEqualsWithDelta(0.95, $gradeC->score, 0.0001);
        $this->assertEqualsWithDelta(0.8667, $lelang->score, 0.0001);
        $this->assertEqualsWithDelta(0.9083, $operasional->score, 0.0001);

        $finance = $this->s->thresholdBranches($this->sariPengeluaran());
        $this->assertEqualsWithDelta(0.95, $finance->score, 0.0001);

        $final = $this->s->combine([$bisnis, $operasional, $finance]);
        $this->assertSame(88.2, $final->percent(1));
    }

    // ---------------------------------------------------------
    // Korwil: Rina, 7 cabang = 4 cabang Sari + Bogor, Sukabumi, Cianjur
    // ---------------------------------------------------------

    public function test_rina_nilai_akhir_89_8(): void
    {
        $revenue = $this->s->capActualPooled(array_merge($this->sariRevenue(), [
            $this->row(29_000_000, 30_000_000, 28_000_000),
            $this->row(18_500_000, 18_000_000, 18_000_000),
            $this->row(12_000_000, 12_000_000, 12_000_000),
        ]));

        $green = $this->s->greenCount(array_merge($this->sariGreen(), [
            $this->g(false, true),   // Bogor
            $this->g(true, true),    // Sukabumi
            $this->g(true, true),    // Cianjur
        ]));

        $bisnis = $this->s->combine([$revenue, $green]);

        $this->assertEqualsWithDelta(0.9356, $revenue->score, 0.0001);
        $this->assertEqualsWithDelta(0.6667, $green->score, 0.0001);
        $this->assertEqualsWithDelta(0.8011, $bisnis->score, 0.0001);

        $gradeC = $this->s->thresholdBranches(array_merge($this->sariGradeC(), [
            $this->lim(6, 10),
            $this->lim(10, 10),
            $this->lim(11, 10),
        ]));
        $lelang = $this->s->thresholdBranches(array_merge($this->sariLelang(), [
            $this->lim(14, 15),
            $this->lim(16, 15),
            $this->lim(15, 15),
        ]));
        $operasional = $this->s->combine([$gradeC, $lelang]);

        $this->assertEqualsWithDelta(0.9571, $gradeC->score, 0.0001);
        $this->assertEqualsWithDelta(0.9143, $lelang->score, 0.0001);
        $this->assertEqualsWithDelta(0.9357, $operasional->score, 0.0001);

        $finance = $this->s->thresholdBranches(array_merge($this->sariPengeluaran(), [
            $this->lim(950_000, 1_000_000),
            $this->lim(1_100_000, 1_000_000),
            $this->lim(1_000_000, 1_000_000),
        ]));
        $this->assertEqualsWithDelta(0.9571, $finance->score, 0.0001);

        $final = $this->s->combine([$bisnis, $operasional, $finance]);
        $this->assertSame(89.8, $final->percent(1));
    }

    public function test_hijau_tanpa_cabang_bertarget_tidak_bisa_dinilai(): void
    {
        $this->assertNull($this->s->greenCount([$this->g(true, false)])->score);
    }

    public function test_cabang_tanpa_ambang_dikeluarkan(): void
    {
        $f = $this->s->thresholdBranches([$this->lim(12, 10), $this->lim(5, null)]);

        $this->assertEqualsWithDelta(0.8, $f->score, 0.0001);
        $this->assertSame(1, $f->used);
        $this->assertSame(1, $f->skipped);
    }

    public function test_pass_fail_maksimal(): void
    {
        $this->assertEqualsWithDelta(1.0, $this->s->passFail(10, 10, 'lower_better')->score, 0.0001);
        $this->assertEqualsWithDelta(0.0, $this->s->passFail(11, 10, 'lower_better')->score, 0.0001);
    }

    public function test_pass_fail_minimal_saklek(): void
    {
        $this->assertEqualsWithDelta(1.0, $this->s->passFail(90, 90)->score, 0.0001);
        $this->assertEqualsWithDelta(0.0, $this->s->passFail(89.99, 90)->score, 0.0001);
    }

    public function test_pass_fail_cabang_share_dan_all(): void
    {
        $rows = [$this->lim(8, 10), $this->lim(12, 10)];

        $this->assertEqualsWithDelta(0.5, $this->s->passFailBranches($rows, 'lower_better')->score, 0.0001);
        $this->assertEqualsWithDelta(0.0, $this->s->passFailBranches($rows, 'lower_better', 'all')->score, 0.0001);
    }

    public function test_bobot_30_30_30_10(): void
    {
        $items = fn(float $t1) => [
            ['score' => new FieldScore($t1), 'weight' => 30],
            ['score' => new FieldScore(0.8), 'weight' => 30],
            ['score' => new FieldScore(1.0), 'weight' => 30],
            ['score' => new FieldScore(0.5), 'weight' => 10],
        ];

        // tugas 1 gagal: kehilangan seluruh 30%
        $this->assertSame(59.0, $this->s->combineWeighted($items(0.0))->percent(1));
        // tugas 1 lulus
        $this->assertSame(89.0, $this->s->combineWeighted($items(1.0))->percent(1));
    }

    public function test_bobot_dinormalisasi_kalau_ada_yang_tidak_bisa_dinilai(): void
    {
        $r = $this->s->combineWeighted([
            ['score' => new FieldScore(0.0), 'weight' => 30],
            ['score' => new FieldScore(0.8), 'weight' => 30],
            ['score' => FieldScore::skipped(FieldScore::NO_TARGET), 'weight' => 30],
            ['score' => new FieldScore(0.5), 'weight' => 10],
        ]);

        $this->assertEqualsWithDelta(0.4143, $r->score, 0.0001);
        $this->assertSame(1, $r->skipped);
    }

    public function test_tanpa_bobot_sama_dengan_rata_rata(): void
    {
        $r = $this->s->combineWeighted([
            ['score' => new FieldScore(0.8), 'weight' => null],
            ['score' => new FieldScore(0.6), 'weight' => null],
        ]);

        $this->assertEqualsWithDelta(0.7, $r->score, 0.0001);
    }
    public function test_status_gabungan_mengikuti_penyebab(): void
    {
        $r = $this->s->combine([
            FieldScore::skipped(FieldScore::NO_DATA),
            FieldScore::skipped(FieldScore::NO_DATA),
        ]);

        $this->assertSame(FieldScore::NO_DATA, $r->status);
    }
}
