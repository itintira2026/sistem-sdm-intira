<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\SystemGuide;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SystemGuideTest extends TestCase
{
    public static function profiles(): array
    {
        return [
            'fo' => [['fo'], 'FO'], 'am' => [['manager'], 'AM'], 'staff' => [['staff'], 'Staff'],
            'korwil with manager' => [['manager', 'korwil'], 'Korwil'], 'korwil alone' => [['korwil'], 'Korwil'],
            'kadiv' => [['kadiv'], 'Kadiv'], 'ketua' => [['ketua'], 'Ketua'],
            'direktur utama' => [['direktur_utama'], 'Direktur Utama'], 'direktur bisnis' => [['direktur_bisnis'], 'Direktur Bisnis'],
            'direktur operasional' => [['direktur_operasional'], 'Direktur Operasional'],
            'owner' => [['owner'], 'Owner'], 'superadmin' => [['superadmin'], 'Superadmin'],
        ];
    }

    private function actor(array $roles): User
    {
        $user = (new User)->forceFill(['id' => 42, 'name' => 'Guide reader', 'username' => 'guide', 'email' => 'guide@test.local', 'is_active' => true]);
        $user->setRelation('roles', new Collection(array_map(fn ($role) => new Role(['name' => $role, 'guard_name' => 'web']), $roles)));
        return $user;
    }

    #[DataProvider('profiles')]
    public function test_page_renders_for_each_role_without_fetching_business_data(array $roles, string $label): void
    {
        $this->actingAs($this->actor($roles))->withoutVite();
        $response = $this->get('/panduan-sistem');
        $response->assertOk()->assertSee('Panduan untuk '.$label)->assertSee('Apa yang ingin Anda lakukan?');
        $response->assertSee('data-guide-card', false)->assertSee('Kembali ke pilihan');
        $this->assertStringNotContainsString(':penilai', $response->getContent());
        $this->assertStringNotContainsString(':bawahan', $response->getContent());
    }

    public function test_guest_and_non_kpi_role(): void
    {
        $this->get('/panduan-sistem')->assertRedirect(route('login'));
        $this->actingAs($this->actor(['hr']))->withoutVite();
        $this->get('/panduan-sistem')->assertOk()->assertSee('Panduan KPI belum tersedia')->assertDontSee('data-guide-card', false);
    }

    public function test_korwil_does_not_inherit_am_identity_or_task_creation(): void
    {
        $data = (new SystemGuide)->forRoles(['manager', 'korwil']);
        $this->assertSame('korwil', $data['profile']);
        $topics = collect($data['sections'])->keyBy('slug');
        $this->assertSame('context', $topics['membuat-tugas']['mode']);
        $this->assertSame([], $topics['membuat-tugas']['links']);
        $this->assertSame('duty', $topics['penilaian-tugas']['mode']);
        $this->assertNotContains('atur-bobot', $topics->keys()->all());
    }

    public function test_links_follow_actual_role_access_including_ketua_exception(): void
    {
        $guide = new SystemGuide;
        $links = fn ($roles, $topic) => array_column(collect($guide->forRoles($roles)['sections'])->keyBy('slug')[$topic]['links'], 'route');
        $this->assertSame(['master.fields.index', 'report-templates.index', 'user-templates.index'], $links(['kadiv'], 'indikator-hasil'));
        $this->assertSame(['user-templates.index'], $links(['direktur_utama'], 'indikator-hasil'));
        $this->assertSame([], $links(['ketua'], 'indikator-hasil'));
        $this->assertSame('context', collect($guide->forRoles(['ketua'])['sections'])->keyBy('slug')['indikator-hasil']['mode']);
        $this->assertArrayNotHasKey('batas-pembanding', collect($guide->forRoles(['fo'])['sections'])->keyBy('slug')->all());
        $this->assertNotContains('tasks.create', $links(['manager'], 'membuat-tugas'));
        $this->assertSame(['role-daily.overview'], $links(['superadmin'], 'laporan-harian'));
        $this->assertSame('context', collect($guide->forRoles(['superadmin'])['sections'])->keyBy('slug')['laporan-harian']['mode']);
        // Real secondary roles keep their accessible duties; no role switch is required.
        $multi = collect($guide->forRoles(['owner', 'kadiv'])['sections'])->keyBy('slug');
        $this->assertSame('duty', $multi['komposisi']['mode']);
        $this->assertNotEmpty($multi['komposisi']['links']);
    }

    public function test_catalog_has_valid_links_tables_and_every_legacy_anchor(): void
    {
        $guide = new SystemGuide;
        $topics = $guide->topics();
        foreach ($topics as $slug => $topic) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $slug);
            $this->assertNotEmpty($topic['blocks']);
            foreach ($topic['links'] as $link) {
                $this->assertTrue(Route::has($link['route']), $link['route']);
            }
            foreach ($topic['blocks'] as $block) {
                foreach ($block['table']['rows'] ?? [] as $row) {
                    $this->assertCount(count($block['table']['headers']), $row, $slug);
                }
            }
        }
        $journeys = $guide->journeys();
        foreach (array_merge(array_keys($topics), ['cek-entry', 'approve-entry']) as $old) {
            $this->assertArrayHasKey($guide->aliases()[$old] ?? $old, $journeys);
        }
        $this->assertCount(count($journeys), $guide->forRoles(['superadmin'])['sections']);
        foreach ($guide->forRoles(['superadmin'])['sections'] as $flow) {
            $this->assertNotEmpty($flow['steps']);
            $this->assertLessThanOrEqual(7, count($flow['steps']), $flow['slug']);
            foreach ($flow['links'] as $link) $this->assertTrue(Route::has($link['route']), $link['route']);
            foreach ($flow['steps'] as $step) {
                $this->assertNotEmpty($step['action']);
                foreach ($step['settings'] as $setting) $this->assertCount(2, $setting);
            }
        }
    }

    public function test_fo_has_four_action_choices_and_no_kadiv_settings_in_their_content(): void
    {
        $data = (new SystemGuide)->forRoles(['fo']);
        $this->assertSame(['pribadi'], array_column($data['groups'], 'id'));
        $this->assertCount(4, array_filter($data['sections'], fn ($s) => $s['mode'] === 'duty'));
        $flow = collect($data['sections'])->keyBy('slug')['isi-entry'];
        $this->assertStringContainsString('AM', $flow['steps'][3]['title']);
        $this->assertNotEmpty($flow['steps'][1]['branches']);
        $this->actingAs($this->actor(['fo']))->withoutVite();
        $this->get('/panduan-sistem')->assertOk()->assertDontSee('data-slug="batas-pembanding"', false)->assertDontSee('data-slug="komposisi"', false);
    }

    public function test_kadiv_cases_are_grouped_and_include_end_to_end_upload_and_result_steps(): void
    {
        $data = (new SystemGuide)->forRoles(['kadiv']);
        $this->assertSame(['persiapan', 'tugas', 'hasil', 'penilaian', 'pribadi'], array_column($data['groups'], 'id'));
        $flows = collect($data['sections'])->keyBy('slug');
        foreach (['tugas-sekali', 'tugas-harian', 'tugas-kumulatif', 'tugas-diisi-atasan'] as $id) {
            $this->assertSame('tugas', $flows[$id]['group']);
            $this->assertCount(6, $flows[$id]['steps']);
        }
        $case = $flows['batas-pembanding'];
        $this->assertSame('hasil', $case['group']);
        $this->assertCount(7, $case['steps']);
        $this->assertSame([['pendapatan_nilai', '10000000'], ['pengeluaran_nilai', '1200000']], $case['steps'][5]['settings']);
        $this->assertStringContainsString('80%', $case['steps'][6]['action']);
        $this->assertNotEmpty($case['references']);
        $this->assertSame([['A', '1200000', '1000000'], ['B', '1200000', '1500000']], $flows['batas-upload']['steps'][5]['table']['rows']);
        $this->assertSame('context', collect((new SystemGuide)->forRoles(['direktur_utama'])['sections'])->keyBy('slug')['hasil-realisasi']['mode']);
    }

    public function test_director_composition_link_uses_kadiv_context(): void
    {
        $flow = collect((new SystemGuide)->forRoles(['direktur_utama'])['sections'])->keyBy('slug')['komposisi'];
        $this->assertSame(['role' => 'kadiv'], $flow['steps'][0]['links'][0]['params']);
    }

    public function test_written_guide_uses_same_content_as_web_page(): void
    {
        $this->assertSame((new SystemGuide)->markdown(), str_replace("\r\n", "\n", file_get_contents(base_path('docs/panduan-pengguna-tugas-kpi.md'))));
    }
}
