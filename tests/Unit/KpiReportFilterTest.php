<?php

namespace Tests\Unit;

use App\Services\Scoring\KpiReportFilter;
use PHPUnit\Framework\TestCase;

class KpiReportFilterTest extends TestCase
{
    private KpiReportFilter $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->f = new KpiReportFilter();
    }

    private function row(int $id, ?float $total, int $excluded = 0, ?string $coverage = null): array
    {
        return [
            'user'     => (object) ['id' => $id, 'name' => "U{$id}"],
            'total'    => ['percent' => $total, 'label' => '', 'tone' => 'gray', 'scored' => $total !== null],
            'excluded' => $excluded,
            'coverage' => $coverage,
        ];
    }

    private function report(): array
    {
        return [
            'role'  => 'fo',
            'mode'  => 'final',
            'rows'  => [$this->row(1, 80.0), $this->row(2, null), $this->row(3, 90.0, 1)],
            'stats' => ['users' => 3, 'scored' => 2, 'average' => 85.0, 'attention' => 1],
        ];
    }

    public function test_null_berarti_semua_tanpa_perubahan(): void
    {
        $report = $this->report();

        $this->assertEquals($report, $this->f->onlyUsers($report, null));
    }

    public function test_hanya_id_diizinkan_dan_ringkasan_dihitung_ulang(): void
    {
        $r = $this->f->onlyUsers($this->report(), [1, 3]);

        $this->assertCount(2, $r['rows']);
        $this->assertSame(2, $r['stats']['users']);
        $this->assertSame(2, $r['stats']['scored']);
        $this->assertSame(85.0, $r['stats']['average']);
        $this->assertSame(1, $r['stats']['attention']);
    }

    public function test_satu_user_ringkasan_mengikuti_user_itu(): void
    {
        $r = $this->f->onlyUsers($this->report(), [1]);

        $this->assertSame(80.0, $r['stats']['average']);
        $this->assertSame(0, $r['stats']['attention']);
    }

    public function test_daftar_kosong_tidak_menampilkan_siapa_pun(): void
    {
        $r = $this->f->onlyUsers($this->report(), []);

        $this->assertSame([], $r['rows']);
        $this->assertSame(0, $r['stats']['users']);
        $this->assertNull($r['stats']['average']);
    }

    public function test_kunci_lain_laporan_tetap_ada(): void
    {
        $r = $this->f->onlyUsers($this->report(), [1]);

        $this->assertSame('final', $r['mode']);
        $this->assertSame('fo', $r['role']);
    }

    public function test_name_search_uses_frozen_identity_and_preserves_scores_after_access_filter(): void
    {
        $report=$this->report();
        $report['rows'][0]['user']->name='Nama Saat Final';
        $report['rows'][0]['user']->username='fo_lama';
        $report['rows'][2]['user']->username='fo_lama_other';
        $authorized=$this->f->onlyUsers($report,[1,2]);
        $found=$this->f->search($authorized,'fo_lama');
        $this->assertSame([$report['rows'][0]],$found['rows']);
        $this->assertSame('final',$found['mode']);
        $this->assertSame(80.0,$found['stats']['average']);
        $this->assertSame($found,$this->f->search($authorized,'Nama Saat Final'));
        $this->assertSame([],$this->f->search($authorized,'missing')['rows']);
    }
}
