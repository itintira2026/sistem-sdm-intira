<?php

namespace Tests\Unit;

use App\Models\Division;
use App\Models\KpiComposition;
use App\Models\ReportCategory;
use App\Models\ReportField;
use App\Models\ReportTemplateItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KpiSettingsViewTest extends TestCase
{
    private User $person;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('kpi_compositions', function (Blueprint $t) {
            $t->id();
            $t->string('subject_key');
            $t->date('period_month');
            $t->string('division');
            $t->float('task_percent');
        });
        $this->division = (new Division)->forceFill(['id' => 1, 'code' => 'finance', 'name' => 'Finance']);
        $actor = (new User)->forceFill(['id' => 1, 'name' => 'Kadiv Finance', 'username' => 'kadiv', 'email' => 'kadiv@test.local']);
        $actor->setRelation('roles', new Collection([new Role(['name' => 'kadiv', 'guard_name' => 'web'])]));
        $actor->setRelation('division', $this->division);
        $this->actingAs($actor)->withoutVite();
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $this->person = (new User)->forceFill(['id' => 42, 'name' => 'Staff Finance', 'username' => 'staff']);
        $this->person->setRelation('division', $this->division);
    }

    private function context(bool $personal = false, bool $locked = false, bool $editable = true): array
    {
        $field = (new ReportField)->forceFill(['id' => 7, 'name' => 'Indikator A', 'code' => 'indikator_a', 'input_type' => 'number', 'formula' => 'ratio', 'direction' => 'higher_better', 'collect_mode' => 'sum', 'level' => 'user', 'input_source' => 'upload']);
        $field->setRelation('category', (new ReportCategory)->forceFill(['id' => 1, 'name' => 'Keuangan']));
        $base = clone $field;
        $base->id = 8;
        $base->name = 'Indikator B';
        $item = new ReportTemplateItem(['field_id' => 7, 'is_kpi' => true, 'weight' => 45, 'formula' => 'pass_fail', 'direction' => 'lower_better', 'collect_mode' => 'latest', 'level' => 'branch', 'limit_value' => 10.5, 'limit_mode' => 'percent_of', 'limit_base_field_id' => 8, 'rollup' => $personal ? 'all' : 'managed', 'auto_source' => 'attendance']);
        if ($locked) {
            $item->activated_at = Carbon::parse('2026-11-01');
        }

        return ['roles' => ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil'], 'role' => 'fo', 'month' => Carbon::parse('2026-11-01'), 'divisionKey' => 'finance', 'divisions' => ['finance' => 'Finance'],
            'fields' => (new Collection([$field, $base]))->keyBy('id'), 'items' => collect([7 => $item]), 'editable' => $editable, 'isSuperadmin' => false, 'draftCount' => $locked ? 0 : 1, 'activeCount' => $locked ? 1 : 0,
            'kinds' => ['staff' => 'Staff'], 'kind' => 'staff', 'subjects' => collect([$this->person]), 'subject' => $this->person, 'divisionLabel' => 'Finance'];
    }

    private function document(string $html): \DOMXPath
    {
        $doc = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new \DOMXPath($doc);
    }

    public function test_closed_advanced_controls_preserve_names_values_and_selection_for_both_templates(): void
    {
        foreach (['report-templates.index' => false, 'user-templates.index' => true] as $view => $personal) {
            $html = view($view, $this->context($personal))->render();
            $this->assertStringContainsString('Pengaturan lanjutan', $html);
            $xpath = $this->document($html);
            foreach (['use', 'kpi', 'weight', 'formula', 'direction', 'collect_mode', 'limit', 'limit_mode', 'limit_base', 'rollup', 'auto_source'] as $key) {
                $nodes = $xpath->query('//*[@name="items[7]['.$key.']"]');
                $this->assertSame(1, $nodes->length, $view.' duplicate or missing '.$key);
                $this->assertFalse($nodes->item(0)->hasAttribute('disabled'));
            }
            $this->assertSame($personal ? 0 : 1, $xpath->query('//*[@name="items[7][level]"]')->length);
            $this->assertSame('45', $xpath->query('//*[@name="items[7][weight]"]')->item(0)->getAttribute('value'));
            $this->assertSame('10.5', $xpath->query('//details//*[@name="items[7][limit]"]')->item(0)->getAttribute('value'));
            foreach (['formula' => 'pass_fail', 'direction' => 'lower_better', 'collect_mode' => 'latest', 'limit_mode' => 'percent_of', 'limit_base' => '8', 'rollup' => $personal ? 'all' : 'managed', 'auto_source' => 'attendance'] as $key => $value) {
                $option = $xpath->query('//*[@name="items[7]['.$key.']"]/option[@selected]');
                $this->assertSame($value, $option->item(0)->getAttribute('value'));
            }
        }
    }

    public function test_active_or_read_only_rows_keep_their_original_disabled_behavior(): void
    {
        foreach ([[true, true], [false, false]] as [$locked,$editable]) {
            $xpath = $this->document(view('report-templates.index', $this->context(false, $locked, $editable))->render());
            foreach ($xpath->query('//*[starts-with(@name,"items[7]")]') as $node) {
                $this->assertTrue($node->hasAttribute('disabled'));
            }
        }
    }

    public function test_result_budget_uses_the_existing_composition_for_role_and_person(): void
    {
        \Illuminate\Support\Facades\DB::table('kpi_compositions')->insert([
            ['subject_key' => 'role:fo', 'period_month' => '2026-11-01', 'division' => 'finance', 'task_percent' => 10],
            ['subject_key' => 'user:42', 'period_month' => '2026-11-01', 'division' => 'finance', 'task_percent' => 40],
        ]);
        $this->assertStringContainsString('Porsi KPI Hasil: 90%', view('report-templates.index', $this->context())->render());
        $this->assertStringContainsString('Porsi KPI Hasil: 60%', view('user-templates.index', $this->context(true))->render());
    }

    public function test_zero_composition_is_distinct_from_not_configured(): void
    {
        $data = ['role' => 'fo', 'roles' => ['fo' => 'FO', 'manager' => 'AM', 'korwil' => 'Korwil', 'staff' => 'Staff'], 'person' => null, 'division' => 'finance', 'month' => Carbon::parse('2026-11-01'), 'people' => collect(), 'setting' => null];
        $html = view('kpi-compositions.index', $data)->render();
        $this->assertStringContainsString('Belum diatur', $html);
        $this->assertStringContainsString('masih memakai perhitungan lama', $html);
        $data['setting'] = new KpiComposition(['task_percent' => 0]);
        $html = view('kpi-compositions.index', $data)->render();
        $this->assertStringContainsString('Komposisi tersimpan', $html);
        $this->assertStringNotContainsString('Angka di bawah adalah rancangan', $html);
    }

    public function test_target_screens_keep_import_fields_and_show_readable_download_names(): void
    {
        $base = $this->context();
        $item = $base['items'][7];
        $item->setRelation('field', $base['fields'][7]);
        $data = $base + ['level' => 'user', 'levels' => ['user' => 'Per orang'], 'completeness' => [['item' => $item, 'formula' => 'ratio', 'columns' => [['header' => 'indikator_a_target', 'filled' => 0]], 'total' => 1]]];
        $html = view('report-targets.index', $data)->render();
        $this->assertStringContainsString('Template_KPI_Hasil_FO_Finance_Per_Orang_2026-11.xlsx', $html);
        $this->assertStringContainsString('indikator_a_target', $html);
        $xpath = $this->document($html);
        $this->assertSame('.xlsx,.xls,.csv', $xpath->query('//input[@name="file"]')->item(0)->getAttribute('accept'));
        $data = $base;
        $data['columns'] = [42 => ['indikator_a_target' => []]];
        $data['headers'] = ['indikator_a_target'];
        $data['completeness'] = [42 => ['filled' => 0, 'total' => 1, 'missing' => ['indikator_a_target']]];
        $html = view('person-targets.index', $data)->render();
        $this->assertStringContainsString('Template_KPI_Hasil_Staff_Finance_Per_Orang_2026-11.xlsx', $html);
        $this->assertStringContainsString('Unduh Template Target &amp; Nilai (.xlsx)', $html);
        $this->assertSame(1,$this->document($html)->query('//form[@method="POST"]/input[@name="kind"][@value="staff"]')->length);
    }
}
