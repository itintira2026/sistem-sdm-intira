<?php

namespace Tests\Unit;

use App\Services\Scoring\KpiSnapshotMapper;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class KpiSnapshotMapperTest extends TestCase
{
    private KpiSnapshotMapper $m;

    protected function setUp(): void
    {
        parent::setUp();
        $this->m = new KpiSnapshotMapper();
    }

    private function row(string $name, ?float $total, int $excluded = 0, ?string $coverage = null): array
    {
        return [
            'user'      => (object) ['id' => 1, 'name' => $name, 'username' => strtolower($name)],
            'branch'    => 'Cabang B',
            'branch_id' => 2,
            'am'        => 'Geu Am 2',
            'korwil'    => 'Hue Korwil 1',
            'fo_count'  => 0,
            'divisions' => [
                'operasional' => ['label' => '68.4%', 'tone' => 'yellow', 'percent' => 68.4, 'scored' => true],
            ],
            'items'     => [
                [
                    'division' => 'operasional',
                    'field_id' => 3,
                    'name' => 'NPL',
                    'weight' => 30,
                    'value' => 1000000,
                    'limit' => 8000000,
                    'label' => 'LULUS',
                    'tone' => 'green',
                    'percent' => 100.0,
                    'points' => 30.0,
                    'scored' => true
                ],
                [
                    'division' => 'bisnis',
                    'field_id' => 5,
                    'name' => 'Revenue',
                    'weight' => 40,
                    'value' => null,
                    'limit' => null,
                    'label' => 'Belum ada data',
                    'tone' => 'gray',
                    'percent' => null,
                    'points' => null,
                    'scored' => false
                ],
            ],
            'total'     => [
                'label' => $total === null ? 'Belum ada data' : "{$total}%",
                'tone' => 'green',
                'percent' => $total,
                'scored' => $total !== null
            ],
            'excluded'  => $excluded,
            'coverage'  => $coverage,
            'moves'     => ['Melapor di 2 cabang: Cabang A (3 laporan), Cabang B (5 laporan)'],
            'notes'     => ['resign tgl 20'],
        ];
    }

    public function test_bolak_balik_lewat_json_tidak_mengubah_baris(): void
    {
        $row = $this->row('Hawa', 68.4, 1, 'Selisih Kas: 0/3 FO punya data');

        $record = json_decode(json_encode($this->m->toRecord($row)), true);

        $this->assertEquals($row, $this->m->fromRecord($record));
        $this->assertSame(68.4, $record['total_percent']);
        $this->assertSame('hawa', $record['username']);
    }

    public function test_laporan_dibangun_dari_baris_simpanan(): void
    {
        $rows = [$this->row('Hawa', 80.0, 1), $this->row('Adam', null), $this->row('Tate', 90.0, 0, 'x: 1/2 FO punya data')];

        $report = $this->m->buildReport('fo', Carbon::create(2026, 10, 1), $rows);

        $this->assertSame(['operasional', 'bisnis'], $report['divisionKeys']);
        $this->assertSame([3, 5], array_column($report['specs'], 'field_id'));
        $this->assertSame(3, $report['stats']['users']);
        $this->assertSame(2, $report['stats']['scored']);
        $this->assertSame(85.0, $report['stats']['average']);
        $this->assertSame(2, $report['stats']['attention']);
    }

    public function test_tanpa_baris_statistik_kosong(): void
    {
        $report = $this->m->buildReport('korwil', Carbon::create(2026, 10, 1), []);

        $this->assertSame([], $report['rows']);
        $this->assertSame(0, $report['stats']['users']);
        $this->assertNull($report['stats']['average']);
    }

    public function test_simpanan_lama_tanpa_penanda_tetap_terbaca(): void
    {
        $record = json_decode(json_encode($this->m->toRecord($this->row('Hawa', 80.0))), true);
        unset($record['payload']['moves'], $record['payload']['notes']);

        $row = $this->m->fromRecord($record);

        $this->assertSame([], $row['moves']);
        $this->assertSame([], $row['notes']);
    }
}
