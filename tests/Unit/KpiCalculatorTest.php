<?php

namespace Tests\Unit;

use App\Services\Daily\AttendanceCalculator;
use App\Services\Scoring\FieldScore;
use App\Services\Scoring\KpiCalculator;
use App\Services\Scoring\KpiScorer;
use PHPUnit\Framework\TestCase;

class KpiCalculatorTest extends TestCase
{
    private KpiCalculator $calc;

    private array $weights = ['bisnis' => 25, 'hr' => 25, 'finance' => 25, 'operasional' => 25];

    protected function setUp(): void
    {
        parent::setUp();
        $this->calc = new KpiCalculator(new KpiScorer());
    }

    private function opsSpecs(): array
    {
        $base = [
            'division' => 'operasional',
            'formula' => 'pass_fail',
            'direction' => 'lower_better',
            'collect_mode' => 'sum',
            'input_source' => 'upload',
            'limit_mode' => 'absolute',
            'limit_base_field_id' => null,
            'limit_value' => null,
            'weight' => null,
            'name' => '',
        ];

        return [
            array_merge($base, [
                'field_id' => 2,
                'name' => 'NPL',
                'weight' => 30,
                'limit_value' => 10,
                'limit_mode' => 'percent_of',
                'limit_base_field_id' => 1
            ]),
            array_merge($base, [
                'field_id' => 3,
                'name' => 'Grade D',
                'weight' => 30,
                'limit_value' => 2,
                'limit_mode' => 'percent_of',
                'limit_base_field_id' => 1
            ]),
            array_merge($base, ['field_id' => 4, 'name' => 'Fraud', 'weight' => 30, 'limit_value' => 0]),
            array_merge($base, [
                'field_id' => 5,
                'name' => 'Tugas Harian',
                'weight' => 10,
                'formula' => 'ratio',
                'direction' => 'higher_better'
            ]),
        ];
    }

    private function d(?float $value, ?float $target = null, ?float $actual = null): array
    {
        return ['value' => $value, 'target' => $target, 'actual' => $actual];
    }

    private function nadia(array $override = []): array
    {
        return $override + [
            1 => $this->d(85_200_000),
            2 => $this->d(3_000_000),
            3 => $this->d(200_000),
            4 => $this->d(0),
            5 => $this->d(21, 25),
        ];
    }

    public function test_nadia_total_98_4(): void
    {
        $r = $this->calc->scoreUser($this->opsSpecs(), $this->nadia(), $this->weights);

        $this->assertSame(98.4, $r['divisions']['operasional']['score']->percent(1));
        $this->assertSame(98.4, $r['total']->percent(1));
    }

    public function test_grade_d_3_persen_gagal_kehilangan_30(): void
    {
        // 3% dari 85,2 jt = 2.556.000 > batas 2% (1.704.000)
        $r = $this->calc->scoreUser($this->opsSpecs(), $this->nadia([3 => $this->d(2_556_000)]), $this->weights);

        $this->assertSame(68.4, $r['total']->percent(1));
    }

    public function test_fraud_satu_rupiah_pun_gagal(): void
    {
        $r = $this->calc->scoreUser($this->opsSpecs(), $this->nadia([4 => $this->d(1)]), $this->weights);

        $this->assertSame(68.4, $r['total']->percent(1));
    }

    public function test_omset_belum_diupload_item_pembanding_dikeluarkan(): void
    {
        // NPL dan Grade D tidak bisa dinilai. Sisa: Fraud 30 x 100% dan Tugas 10 x 84%.
        $r = $this->calc->scoreUser($this->opsSpecs(), $this->nadia([1 => $this->d(null)]), $this->weights);

        $items = $r['divisions']['operasional']['items'];

        $this->assertSame(FieldScore::NO_DATA, $items[0]['score']->status);
        $this->assertSame(FieldScore::NO_DATA, $items[1]['score']->status);
        $this->assertSame(96.0, $r['total']->percent(1));
    }

    public function test_dua_divisi_bobot_sama(): void
    {
        $bisnis = [
            'field_id' => 6,
            'name' => 'Revenue',
            'division' => 'bisnis',
            'weight' => null,
            'formula' => 'cap_actual',
            'direction' => 'higher_better',
            'collect_mode' => 'sum',
            'input_source' => 'form',
            'limit_value' => null,
            'limit_mode' => 'absolute',
            'limit_base_field_id' => null,
        ];

        $data = $this->nadia([6 => $this->d(3_100_000, 3_000_000, 2_400_000)]);
        $r = $this->calc->scoreUser(array_merge($this->opsSpecs(), [$bisnis]), $data, $this->weights);

        $this->assertSame(80.0, $r['divisions']['bisnis']['score']->percent(1));
        $this->assertSame(89.2, $r['total']->percent(1)); // (80 + 98,4) / 2
    }

    public function test_bobot_divisi_bisa_ditimpa(): void
    {
        $bisnis = [
            'field_id' => 6,
            'name' => 'Revenue',
            'division' => 'bisnis',
            'weight' => null,
            'formula' => 'cap_actual',
            'direction' => 'higher_better',
            'collect_mode' => 'sum',
            'input_source' => 'form',
            'limit_value' => null,
            'limit_mode' => 'absolute',
            'limit_base_field_id' => null,
        ];

        $data = $this->nadia([6 => $this->d(3_100_000, 3_000_000, 2_400_000)]);
        $r = $this->calc->scoreUser(
            array_merge($this->opsSpecs(), [$bisnis]),
            $data,
            ['bisnis' => 70, 'operasional' => 30]
        );

        $this->assertSame(85.5, $r['total']->percent(1)); // 0,8 x 0,7 + 0,984 x 0,3 = 0,8552
    }

    public function test_batas_dari_file_upload_kalau_template_tidak_mengisi(): void
    {
        $spec = array_merge($this->opsSpecs()[2], ['limit_value' => null, 'weight' => null]);

        $ok = $this->calc->scoreUser([$spec], [4 => $this->d(5, 10)], ['operasional' => 25]);
        $bad = $this->calc->scoreUser([$spec], [4 => $this->d(11, 10)], ['operasional' => 25]);

        $this->assertSame(100.0, $ok['total']->percent(1));
        $this->assertSame(0.0, $bad['total']->percent(1));
    }

    public function test_item_green_count_belum_didukung_dan_dikeluarkan(): void
    {
        $spec = array_merge($this->opsSpecs()[0], ['formula' => 'green_count']);
        $r = $this->calc->scoreUser([$spec], $this->nadia(), $this->weights);

        $this->assertSame(FieldScore::UNSUPPORTED, $r['divisions']['operasional']['items'][0]['score']->status);
        $this->assertNull($r['total']->score);
    }

    private function attendanceSpec(): array
    {
        return [
            'field_id' => 9,
            'name' => 'Tugas Harian',
            'division' => 'operasional',
            'weight' => 10,
            'formula' => 'ratio',
            'direction' => 'higher_better',
            'collect_mode' => 'sum',
            'input_source' => 'upload',
            'limit_value' => null,
            'limit_mode' => 'absolute',
            'limit_base_field_id' => null,
            'rollup' => 'self',
            'auto_source' => 'attendance',
        ];
    }

    public function test_kepatuhan_otomatis_dihitung_sebagai_rasio(): void
    {
        $att = new AttendanceCalculator();
        $entry = $att->toEntry($att->compute(
            ['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05'],
            ['2026-11-02', '2026-11-03', '2026-11-05'],
            '2026-11-05'
        ));

        $r = $this->calc->scoreUser([$this->attendanceSpec()], [9 => $entry], $this->weights);

        $this->assertSame(75.0, $r['total']->percent(1));
    }

    public function test_kepatuhan_tanpa_hari_kerja_tidak_bisa_dinilai(): void
    {
        $att = new AttendanceCalculator();
        $entry = $att->toEntry($att->compute([], [], '2026-11-05'));

        $r = $this->calc->scoreUser([$this->attendanceSpec()], [9 => $entry], $this->weights);

        $this->assertSame(FieldScore::NO_TARGET, $r['divisions']['operasional']['items'][0]['score']->status);
        $this->assertNull($r['total']->score);
    }

    private function staffSpecs(): array
    {
        $base = [
            'division' => 'finance',
            'collect_mode' => 'sum',
            'input_source' => 'upload',
            'direction' => 'higher_better',
            'limit_value' => null,
            'limit_mode' => 'absolute',
            'limit_base_field_id' => null,
            'rollup' => 'self',
            'auto_source' => null,
        ];

        return [
            array_merge($base, ['field_id' => 20, 'name' => 'Closing', 'weight' => 45, 'formula' => 'ratio']),
            array_merge($base, [
                'field_id' => 21,
                'name' => 'Selisih',
                'weight' => 45,
                'formula' => 'pass_fail',
                'direction' => 'lower_better',
                'limit_value' => 0
            ]),
            array_merge($base, [
                'field_id' => 22,
                'name' => 'Tugas Harian',
                'weight' => 10,
                'formula' => 'ratio',
                'input_source' => 'daily',
                'auto_source' => 'attendance'
            ]),
        ];
    }

    public function test_staf_semua_item_lulus(): void
    {
        $data = [20 => $this->d(20, 22), 21 => $this->d(0), 22 => $this->d(8, 10)];

        $r = $this->calc->scoreUser($this->staffSpecs(), $data, ['finance' => 25]);

        $this->assertSame(93.9, $r['total']->percent(1)); // 45 x 20/22 + 45 + 10 x 0,8
    }

    public function test_staf_selisih_satu_rupiah_gagal(): void
    {
        $data = [20 => $this->d(20, 22), 21 => $this->d(1), 22 => $this->d(8, 10)];

        $r = $this->calc->scoreUser($this->staffSpecs(), $data, ['finance' => 25]);

        $this->assertSame(48.9, $r['total']->percent(1));
    }

    public function test_staf_data_belum_diupload_dikeluarkan_dan_bobot_dinormalisasi(): void
    {
        $data = [20 => $this->d(null, 22), 21 => $this->d(0), 22 => $this->d(8, 10)];

        $r = $this->calc->scoreUser($this->staffSpecs(), $data, ['finance' => 25]);

        $this->assertSame(96.4, $r['total']->percent(1)); // (45 + 8) / 55
    }
}
