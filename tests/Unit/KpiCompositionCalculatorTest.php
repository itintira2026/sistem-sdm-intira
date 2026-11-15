<?php

namespace Tests\Unit;

use App\Services\Scoring\KpiCompositionCalculator;
use PHPUnit\Framework\TestCase;

class KpiCompositionCalculatorTest extends TestCase
{
    public function test_document_example_matches_flow_a_without_rounding(): void
    {
        $result = (new KpiCompositionCalculator)->calculate([
            'finance' => ['ratio' => .1, 'task' => 1, 'result' => .93],
            'operasional' => ['ratio' => .2, 'task' => .96, 'result' => .9],
            'bisnis' => ['ratio' => .3, 'task' => .96, 'result' => .85],
            'hr' => ['ratio' => .4, 'task' => .975, 'result' => .98],
        ]);
        $this->assertEqualsWithDelta(.97, $result['task'], 1e-12);
        $this->assertEqualsWithDelta(274 / 300, $result['result'], 1e-12);
        $this->assertEqualsWithDelta(.9275, $result['total'], 1e-12);
        $this->assertEqualsWithDelta($result['flow_a'], $result['total'], 1e-12);
    }

    public function test_varied_ratios_and_scores_match_independent_flow_a(): void
    {
        $calc = new KpiCompositionCalculator;
        for ($i = 0; $i < 500; $i++) {
            $input = [];
            $expected = 0;
            for ($d = 0; $d < 4; $d++) {
                $r = (($i * 17 + $d * 23) % 101) / 100;
                $t = (($i * 13 + $d * 7) % 10001) / 10000;
                $h = (($i * 43 + $d * 11) % 10001) / 10000;
                $input[(string) $d] = ['ratio' => $r, 'task' => $t, 'result' => $h];
                $expected += ($r * $t + (1 - $r) * $h) / 4;
            }
            $this->assertEqualsWithDelta($expected, $calc->calculate($input)['total'], 1e-12);
        }
    }

    public function test_staff_uses_own_division_without_dividing_by_four(): void
    {
        $r = (new KpiCompositionCalculator)->calculate(['hr' => ['ratio' => .4, 'task' => .975, 'result' => .98]]);
        $this->assertEqualsWithDelta(.978, $r['total'], 1e-12);
    }

    public function test_zero_share_baskets_do_not_divide_by_zero(): void
    {
        $calc = new KpiCompositionCalculator;
        $this->assertEqualsWithDelta(.85, $calc->calculate(['a' => ['ratio' => 0, 'task' => null, 'result' => .85]])['total'], 1e-12);
        $this->assertEqualsWithDelta(.7, $calc->calculate(['a' => ['ratio' => 1, 'task' => .7, 'result' => null]])['total'], 1e-12);
    }

    public function test_missing_data_does_not_redistribute_division_weights(): void
    {
        $r = (new KpiCompositionCalculator)->calculate([
            'a' => ['ratio' => .5, 'task' => 1, 'result' => 1],
            'b' => ['ratio' => .5, 'task' => null, 'result' => 1],
        ]);
        $this->assertNull($r['total']);
        $this->assertNull($r['task']);
    }

    public function test_task_basket_can_be_shown_while_results_are_incomplete(): void
    {
        $r = (new KpiCompositionCalculator)->calculate(['hr' => ['ratio' => .4, 'task' => .975, 'result' => null]]);
        $this->assertEqualsWithDelta(.975, $r['task'], 1e-12);
        $this->assertNull($r['result']);
        $this->assertNull($r['total']);
    }
}
