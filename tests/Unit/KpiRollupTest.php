<?php

namespace Tests\Unit;

use App\Services\Scoring\FieldScore;
use App\Services\Scoring\KpiAggregator;
use App\Services\Scoring\KpiCalculator;
use App\Services\Scoring\KpiScorer;
use PHPUnit\Framework\TestCase;

class KpiRollupTest extends TestCase
{
    private KpiAggregator $agg;
    private KpiCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agg = new KpiAggregator();
        $this->calc = new KpiCalculator(new KpiScorer());
    }

    private function d(?float $v, ?float $t = null, ?float $a = null): array
    {
        return ['value' => $v, 'target' => $t, 'actual' => $a];
    }

    /** field 1 omset, 2 NPL, 3 Grade D, 4 Fraud */
    private function fo(float $omset, float $npl, float $gradeD, float $fraud): array
    {
        return [1 => $this->d($omset), 2 => $this->d($npl), 3 => $this->d($gradeD), 4 => $this->d($fraud)];
    }

    private function dataByFo(float $fraudFo11 = 2_000_000): array
    {
        return [
            10 => $this->fo(100_000_000, 8_000_000, 300_000, 0),
            11 => $this->fo(200_000_000, 15_000_000, 800_000, $fraudFo11),
        ];
    }

    private function specs(float $gradeLimit, float $fraudLimit, string $fraudMode): array
    {
        $base = [
            'division' => 'operasional',
            'formula' => 'pass_fail',
            'direction' => 'lower_better',
            'collect_mode' => 'sum',
            'input_source' => 'upload',
            'rollup' => 'managed',
            'limit_mode' => 'percent_of',
            'limit_base_field_id' => 1,
            'limit_value' => null,
            'weight' => 30,
            'name' => '',
        ];

        return [
            array_merge($base, ['field_id' => 2, 'name' => 'NPL', 'limit_value' => 10]),
            array_merge($base, ['field_id' => 3, 'name' => 'Grade D', 'limit_value' => $gradeLimit]),
            array_merge($base, [
                'field_id' => 4,
                'name' => 'Fraud',
                'limit_value' => $fraudLimit,
                'limit_mode' => $fraudMode,
                'limit_base_field_id' => $fraudMode === 'absolute' ? null : 1
            ]),
            array_merge($base, [
                'field_id' => 5,
                'name' => 'Tugas Harian',
                'weight' => 10,
                'formula' => 'ratio',
                'direction' => 'higher_better',
                'rollup' => 'self',
                'limit_mode' => 'absolute',
                'limit_base_field_id' => null
            ]),
        ];
    }

    private function scoreFor(array $foIds, array $specs, array $dataByFo): array
    {
        $data = $this->agg->sum($foIds, $dataByFo, [1, 2, 3, 4]);
        $data[5] = $this->d(20, 25); // tugas harian sendiri: 20 dari 25 hari = 80%

        return $this->calc->scoreUser($specs, $data, ['operasional' => 25]);
    }

    // ---------------------------------------------------------
    // Penjumlahan
    // ---------------------------------------------------------

    public function test_jumlah_dan_cakupan(): void
    {
        $r = $this->agg->sum([10, 11], $this->dataByFo(), [1]);

        $this->assertSame(300_000_000.0, $r[1]['value']);
        $this->assertSame(2, $r[1]['covered']);
        $this->assertSame(2, $r[1]['total']);
    }

    public function test_fo_tanpa_data_tidak_ikut_dijumlah(): void
    {
        $data = $this->dataByFo();
        $data[11][1] = $this->d(null);

        $r = $this->agg->sum([10, 11], $data, [1]);

        $this->assertSame(100_000_000.0, $r[1]['value']);
        $this->assertSame(1, $r[1]['covered']);
    }

    public function test_semua_fo_tanpa_data_hasilnya_null(): void
    {
        $this->assertNull($this->agg->sum([10], [10 => [1 => $this->d(null)]], [1])[1]['value']);
        $this->assertNull($this->agg->sum([], [], [1])[1]['value']);
    }

    // ---------------------------------------------------------
    // Korwil: batas Grade D 0,5% dan Fraud 1% dari omset wilayah
    // ---------------------------------------------------------

    public function test_korwil_lulus_semua(): void
    {
        // omset 300 jt, NPL 23 jt (7,7%), Grade D 1,1 jt (0,37%), Fraud 2 jt (0,67%)
        $r = $this->scoreFor([10, 11], $this->specs(0.5, 1, 'percent_of'), $this->dataByFo());

        $this->assertSame(98.0, $r['total']->percent(1)); // 90 + 10 x 80%
    }

    public function test_korwil_fraud_di_atas_1_persen_gagal(): void
    {
        $r = $this->scoreFor([10, 11], $this->specs(0.5, 1, 'percent_of'), $this->dataByFo(4_000_000));

        $this->assertSame(68.0, $r['total']->percent(1));
    }

    public function test_korwil_fraud_tepat_1_persen_lulus(): void
    {
        $r = $this->scoreFor([10, 11], $this->specs(0.5, 1, 'percent_of'), $this->dataByFo(3_000_000));

        $this->assertSame(98.0, $r['total']->percent(1));
    }

    // ---------------------------------------------------------
    // AM: batas Grade D 1% dan Fraud Rp0
    // ---------------------------------------------------------

    public function test_am_dengan_fo_bersih_lulus(): void
    {
        $r = $this->scoreFor([10], $this->specs(1, 0, 'absolute'), $this->dataByFo());

        $this->assertSame(98.0, $r['total']->percent(1));
    }

    public function test_am_fo_berfraud_gagal_di_fraud(): void
    {
        $r = $this->scoreFor([11], $this->specs(1, 0, 'absolute'), $this->dataByFo());

        $this->assertSame(68.0, $r['total']->percent(1));
    }

    // public function test_cakupan_semua_fo_belum_didukung(): void
    // {
    //     $specs = $this->specs(1, 0, 'absolute');
    //     $specs[0]['rollup'] = 'all';

    //     $r = $this->scoreFor([10], $specs, $this->dataByFo());

    //     $this->assertSame(FieldScore::UNSUPPORTED, $r['divisions']['operasional']['items'][0]['score']->status);
    // }

    private function pooledSpec(int $fieldId, string $formula): array
    {
        return [
            'field_id' => $fieldId,
            'name' => 'X',
            'division' => 'bisnis',
            'weight' => null,
            'formula' => $formula,
            'direction' => 'higher_better',
            'collect_mode' => 'sum',
            'input_source' => 'form',
            'rollup' => 'managed',
            'limit_value' => null,
            'limit_mode' => 'absolute',
            'limit_base_field_id' => null,
        ];
    }

    public function test_revenue_naik_ke_atas_dibatasi_per_fo(): void
    {
        $dataByFo = [
            10 => [6 => $this->d(3_100_000, 3_000_000, 2_400_000)],  // dihitung 2,4 jt
            11 => [6 => $this->d(4_000_000, 4_000_000, 4_000_000)],
            12 => [6 => $this->d(1_500_000, 2_000_000, 2_000_000)],
        ];
        $spec = $this->pooledSpec(6, 'cap_actual');

        $am = $this->calc->scoreUser([$spec], $this->agg->sum([10, 11], $dataByFo, [6]), ['bisnis' => 25]);
        $korwil = $this->calc->scoreUser([$spec], $this->agg->sum([10, 11, 12], $dataByFo, [6]), ['bisnis' => 25]);

        $this->assertEqualsWithDelta(0.9143, $am['total']->score, 0.0001);      // (2,4 + 4) / (3 + 4)
        $this->assertEqualsWithDelta(0.8778, $korwil['total']->score, 0.0001);  // 7,9 / 9
    }

    public function test_rasio_naik_ke_atas_dijumlah_per_fo(): void
    {
        $dataByFo = [
            10 => [7 => $this->d(24, 30)],
            11 => [7 => $this->d(40, 40)],
            12 => [7 => $this->d(30, 30)],
        ];
        $spec = $this->pooledSpec(7, 'ratio');

        $am = $this->calc->scoreUser([$spec], $this->agg->sum([10, 11], $dataByFo, [7]), ['bisnis' => 25]);
        $korwil = $this->calc->scoreUser([$spec], $this->agg->sum([10, 11, 12], $dataByFo, [7]), ['bisnis' => 25]);

        $this->assertEqualsWithDelta(0.9143, $am['total']->score, 0.0001);      // 64 / 70
        $this->assertEqualsWithDelta(0.94, $korwil['total']->score, 0.0001);    // 94 / 100
    }

    public function test_fo_tanpa_target_dikeluarkan_dari_rasio_gabungan(): void
    {
        $dataByFo = [
            10 => [7 => $this->d(24, 30)],
            11 => [7 => $this->d(50, null)],
        ];

        $data = $this->agg->sum([10, 11], $dataByFo, [7]);
        $r = $this->calc->scoreUser([$this->pooledSpec(7, 'ratio')], $data, ['bisnis' => 25]);

        $this->assertEqualsWithDelta(0.8, $r['total']->score, 0.0001);
    }

    public function test_target_fo_disesuaikan_mengubah_nilai_atasan(): void
    {
        $spec = $this->pooledSpec(6, 'cap_actual');

        $score = function (?float $targetFo11) use ($spec) {
            $dataByFo = [
                10 => [6 => $this->d(2_400_000, 3_000_000, 3_000_000)],
                11 => [6 => $this->d(1_000_000, $targetFo11, 1_000_000)], // FO yang resign
            ];

            $data = $this->agg->sum([10, 11], $dataByFo, [6]);

            return $this->calc->scoreUser([$spec], $data, ['bisnis' => 25])['total'];
        };

        $this->assertEqualsWithDelta(0.5667, $score(3_000_000)->score, 0.0001); // target penuh: 3,4 / 6
        $this->assertEqualsWithDelta(0.68, $score(2_000_000)->score, 0.0001);   // disesuaikan: 3,4 / 5
        $this->assertEqualsWithDelta(0.8, $score(0)->score, 0.0001);            // 0: dikeluarkan, 2,4 / 3
        $this->assertEqualsWithDelta(0.8, $score(null)->score, 0.0001);         // tanpa target: dikeluarkan
    }
    public function test_cakupan_semua_fo_kini_dihitung(): void
    {
        $specs = $this->specs(1, 0, 'absolute');
        $specs[0]['rollup'] = 'all';

        $r = $this->scoreFor([10], $specs, $this->dataByFo());

        $this->assertNotSame(FieldScore::UNSUPPORTED, $r['divisions']['operasional']['items'][0]['score']->status);
    }

    public function test_staf_operasional_dari_jumlah_seluruh_fo(): void
    {
        $dataByFo = [
            10 => $this->fo(100_000_000, 8_000_000, 300_000, 0),
            11 => $this->fo(200_000_000, 15_000_000, 800_000, 0),
        ];

        $make = function (float $gradeLimit) {
            $specs = $this->specs($gradeLimit, 1, 'percent_of');

            foreach (array_slice(array_keys($specs), 0, 3) as $i) {
                $specs[$i]['rollup'] = 'all';
            }

            return $specs;
        };

        // total omset 300 jt, NPL 23 jt (7,7%), Grade D 1,1 jt (0,37%), Fraud 0
        $pass = $this->scoreFor([10, 11], $make(0.5), $dataByFo);
        $fail = $this->scoreFor([10, 11], $make(0.25), $dataByFo);

        $this->assertSame(98.0, $pass['total']->percent(1));  // 90 + 10 x 80%
        $this->assertSame(68.0, $fail['total']->percent(1));  // Grade D 0,37% > 0,25% gagal
    }
}
