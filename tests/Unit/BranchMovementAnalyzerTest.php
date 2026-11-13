<?php

namespace Tests\Unit;

use App\Services\Scoring\BranchMovementAnalyzer;
use PHPUnit\Framework\TestCase;

class BranchMovementAnalyzerTest extends TestCase
{
    private BranchMovementAnalyzer $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = new BranchMovementAnalyzer();
    }

    private function b(int $id, int $count, string $first): array
    {
        return ['branch_id' => $id, 'count' => $count, 'first' => $first];
    }

    public function test_satu_cabang_tanpa_catatan(): void
    {
        $this->assertNull($this->a->foNote([], []));
        $this->assertNull($this->a->foNote([$this->b(2, 5, '2026-11-02')], [2 => 'Cabang B']));
    }

    public function test_dua_cabang_diurutkan_dari_yang_pertama(): void
    {
        $note = $this->a->foNote(
            [$this->b(3, 5, '2026-11-10'), $this->b(2, 3, '2026-11-02')],
            [2 => 'Cabang B', 3 => 'Cabang C']
        );

        $this->assertSame('Melapor di 2 cabang: Cabang B (3 laporan), Cabang C (5 laporan)', $note);
    }

    public function test_cabang_tak_dikenal_memakai_id(): void
    {
        $note = $this->a->foNote([$this->b(9, 1, '2026-11-02'), $this->b(2, 1, '2026-11-03')], [2 => 'Cabang B']);

        $this->assertStringContainsString('Cabang #9 (1 laporan)', $note);
    }

    public function test_fo_binaan_yang_juga_melapor_di_cabang_lain(): void
    {
        $reports = [10 => [1 => 5], 11 => [1 => 2, 9 => 3]];

        $m = $this->a->movement([1], [10, 11], $reports);

        $this->assertSame(['in' => 1, 'out' => 0], $m);
    }

    public function test_fo_yang_sempat_melapor_di_cabang_tapi_kini_di_tempat_lain(): void
    {
        $reports = [10 => [1 => 5], 12 => [1 => 4]];

        $m = $this->a->movement([1], [10], $reports);

        $this->assertSame(['in' => 0, 'out' => 1], $m);
    }

    public function test_tanpa_perpindahan_hasilnya_nol(): void
    {
        $m = $this->a->movement([1, 2], [10, 11], [10 => [1 => 5], 11 => [2 => 3]]);

        $this->assertSame(['in' => 0, 'out' => 0], $m);
    }

    public function test_catatan_manajer(): void
    {
        $this->assertSame([], $this->a->managerNotes(0, 0));
        $this->assertSame(['2 FO binaan juga melapor di cabang lain bulan ini'], $this->a->managerNotes(2, 0));
        $this->assertSame(['1 FO sempat melapor di cabang yang dipegang tapi kini di cabang lain'], $this->a->managerNotes(0, 1));
        $this->assertCount(2, $this->a->managerNotes(1, 1));
    }
}
