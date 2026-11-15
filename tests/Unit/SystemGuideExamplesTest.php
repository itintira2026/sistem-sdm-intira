<?php

namespace Tests\Unit;

use App\Models\ReportField;
use App\Models\ReportTemplateItem;
use App\Services\KpiDataLoader;
use App\Services\ReportTargetService;
use App\Services\Scoring\FieldScore;
use App\Services\Scoring\KpiCalculator;
use App\Services\Scoring\KpiCompositionCalculator;
use App\Services\Scoring\KpiScorer;
use App\Services\Target\TargetRowParser;
use App\Support\SystemGuide;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemGuideExamplesTest extends TestCase
{
    private function spec(array $override = []): array
    {
        return array_merge(['field_id' => 2, 'name' => 'Pengeluaran', 'division' => 'finance', 'weight' => 6,
            'formula' => 'threshold', 'direction' => 'lower_better', 'input_source' => 'upload', 'collect_mode' => 'sum',
            'limit_value' => 10, 'limit_mode' => 'percent_of', 'limit_base_field_id' => 1], $override);
    }

    private function score(array $spec, array $data): array
    {
        return (new KpiCalculator(new KpiScorer))->scoreUser([$spec], $data, ['finance' => 25])['divisions']['finance']['items'][0];
    }

    public function test_all_rows_of_comparator_tutorial_match_actual_calculator(): void
    {
        $topic = (new SystemGuide)->topics()['batas-pembanding'];
        $rows = collect($topic['blocks'])->firstWhere('title', 'Variasi pada pendapatan Rp10 juta')['table']['rows'];
        foreach ($rows as [$expense, $limit, $threshold, $passFail]) {
            $data = [1 => ['value' => 10_000_000], 2 => ['value' => (float) $expense]];
            foreach (['threshold' => $threshold, 'pass_fail' => $passFail] as $method => $expected) {
                $row = $this->score($this->spec(['formula' => $method]), $data);
                $this->assertEquals((float) $limit, $row['limit']);
                $this->assertEquals((float) rtrim($expected, '%'), $row['score']->percent(2));
            }
        }
        $changed = $this->score($this->spec(), [1 => ['value' => 20_000_000], 2 => ['value' => 1_200_000]]);
        $this->assertSame(2_000_000.0, $changed['limit']);
        $this->assertSame(100.0, $changed['score']->percent());
        $this->assertEqualsWithDelta(4.8, 6 * .8, 1e-12);
    }

    public function test_fixed_uploaded_missing_and_zero_limits_match_tutorial(): void
    {
        $fixedRows = collect((new SystemGuide)->topics()['batas-tetap']['blocks'])->firstWhere('title', 'Contoh angka dan skor')['table']['rows'];
        foreach ($fixedRows as [$expense, $limit, $expected]) {
            $row = $this->score($this->spec(['limit_mode' => 'absolute', 'limit_value' => (float) $limit]), [2 => ['value' => (float) $expense, 'target' => 42]]);
            $this->assertEquals((float) rtrim($expected, '%'), $row['score']->percent());
            $this->assertEquals((float) $limit, $row['limit']); // fixed limit wins over uploaded 42
        }
        $uploadedRows = collect((new SystemGuide)->topics()['batas-upload']['blocks'])->firstWhere('title', 'Nilai sama, batas berbeda')['table']['rows'];
        foreach ($uploadedRows as [$name, $value, $limit, $expected]) {
            $row = $this->score($this->spec(['limit_value' => null]), [2 => ['value' => (float) $value, 'target' => (float) $limit]]);
            $this->assertEquals((float) rtrim($expected, '%'), $row['score']->percent(), $name);
        }
        $this->assertSame(FieldScore::NO_DATA, $this->score($this->spec(), [2 => ['value' => 10]])['score']->status);
        $this->assertSame(FieldScore::NO_TARGET, $this->score($this->spec(['limit_value' => null]), [2 => ['value' => 10]])['score']->status);
        foreach (['threshold', 'pass_fail'] as $method) {
            foreach (['higher_better', 'lower_better'] as $direction) {
                foreach ([0, 1] as $value) {
                    $row = $this->score($this->spec(['formula' => $method, 'direction' => $direction]), [1 => ['value' => 0], 2 => ['value' => $value]]);
                    $this->assertEquals($direction === 'higher_better' || $value === 0 ? 100 : 0, $row['score']->percent());
                }
            }
        }
    }

    public function test_uploaded_comparator_columns_parser_loader_and_scoring_work_together(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('report_fields', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('code'); $t->string('input_source'); $t->string('input_type'); $t->timestamps();
        });
        Schema::create('report_targets', function (Blueprint $t) {
            $t->id(); $t->date('period_month'); $t->unsignedBigInteger('field_id'); $t->string('subject_type');
            $t->unsignedBigInteger('subject_id'); $t->float('target')->nullable(); $t->float('actual')->nullable(); $t->timestamps();
        });
        $service = app(ReportTargetService::class);
        $columns = [];
        foreach ([1 => ['Pendapatan', 'pendapatan'], 2 => ['Pengeluaran', 'pengeluaran']] as $id => [$name, $code]) {
            $field = new ReportField;
            $field->forceFill(['id' => $id, 'name' => $name, 'code' => $code, 'input_source' => 'upload', 'input_type' => 'number'])->save();
            $item = new ReportTemplateItem(['field_id' => $id, 'is_kpi' => $id === 2, 'formula' => 'threshold', 'limit_value' => $id === 2 ? 10 : null, 'rollup' => 'self']);
            $item->setRelation('field', $field);
            $this->assertTrue($service->needsUpload($item));
            foreach ($service->columnsFor($item) as $col) $columns[$col['header']] = $col + ['field_id' => $id];
        }
        $this->assertSame(['pendapatan_nilai', 'pengeluaran_nilai'], array_keys($columns));
        [$attrs, $errors] = (new TargetRowParser)->parse(['pendapatan_nilai' => 10_000_000, 'pengeluaran_nilai' => 1_200_000], $columns);
        $this->assertSame([], $errors);
        foreach ($attrs as $fieldId => $values) {
            // Keep DATE storage identical to MySQL (SQLite does not coerce datetime to DATE).
            DB::table('report_targets')->insert($values + ['period_month' => '2026-11-01', 'field_id' => $fieldId, 'subject_type' => 'user', 'subject_id' => 42]);
        }
        $data = app(KpiDataLoader::class)->forUsers([42], Carbon::parse('2026-11-01'), [1, 2]);
        $this->assertSame(80.0, $this->score($this->spec(), $data[42])['score']->percent());
        $this->assertSame(FieldScore::NO_DATA, $this->score($this->spec(), app(KpiDataLoader::class)->forUsers([42], Carbon::parse('2026-12-01'), [1, 2])[42])['score']->status);
    }

    public function test_other_method_examples_and_composition(): void
    {
        $scorer = new KpiScorer;
        foreach ([0 => 0, 8 => 80, 10 => 100, 12 => 100] as $value => $expected) {
            $this->assertEquals($expected, $scorer->ratio($value, 10)->percent());
        }
        $this->assertSame(80.0, $scorer->capActual(3_100_000, 3_000_000, 2_400_000)->percent());
        $this->assertSame(66.67, $scorer->capActual(2_000_000, 3_000_000, 2_400_000)->percent(2));
        $this->assertSame(42.5, $scorer->ratioPooled([['value' => 8, 'target' => 10], ['value' => 9, 'target' => 30]])->percent());
        $this->assertSame(0.0, $scorer->passFail(5.01, 5, 'lower_better')->percent());
        foreach ([['finance'], ['finance', 'hr', 'bisnis', 'operasional']] as $divisions) {
            $result = (new KpiCompositionCalculator)->calculate(array_fill_keys($divisions, ['ratio' => .4, 'task' => .8, 'result' => .9]));
            $this->assertEqualsWithDelta(.86, $result['total'], 1e-12);
            $this->assertEqualsWithDelta($result['flow_a'], $result['total'], 1e-12);
        }
    }
}
