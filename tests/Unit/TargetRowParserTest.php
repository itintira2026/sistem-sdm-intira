<?php

namespace Tests\Unit;

use App\Services\Target\TargetRowParser;
use PHPUnit\Framework\TestCase;

class TargetRowParserTest extends TestCase
{
    private TargetRowParser $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->p = new TargetRowParser();
    }

    private function allowed(): array
    {
        return [
            'x_nilai'        => ['field_id' => 5, 'attr' => 'actual', 'kind' => 'number'],
            'x_target'       => ['field_id' => 5, 'attr' => 'target', 'kind' => 'number'],
            'g_target_hijau' => ['field_id' => 6, 'attr' => 'target', 'kind' => 'yesno'],
        ];
    }

    public function test_angka_dikelompokkan_per_field(): void
    {
        [$attrs, $errors] = $this->p->parse(['x_nilai' => '20', 'x_target' => 22], $this->allowed());

        $this->assertSame([], $errors);
        $this->assertEquals([5 => ['actual' => 20.0, 'target' => 22.0]], $attrs);
    }

    public function test_nol_diterima(): void
    {
        [$attrs, $errors] = $this->p->parse(['x_nilai' => '0'], $this->allowed());

        $this->assertSame([], $errors);
        $this->assertEquals([5 => ['actual' => 0.0]], $attrs);
    }

    public function test_ya_dan_tidak(): void
    {
        [$yes] = $this->p->parse(['g_target_hijau' => 'YA'], $this->allowed());
        [$no] = $this->p->parse(['g_target_hijau' => ' tidak '], $this->allowed());

        $this->assertSame(1, $yes[6]['target']);
        $this->assertSame(0, $no[6]['target']);
    }

    public function test_isi_ya_tidak_yang_salah_ditolak(): void
    {
        [, $errors] = $this->p->parse(['g_target_hijau' => 'mungkin'], $this->allowed());

        $this->assertSame(["g_target_hijau: isi 'ya' atau 'tidak'."], $errors);
    }

    public function test_angka_negatif_dan_teks_ditolak(): void
    {
        [, $negative] = $this->p->parse(['x_nilai' => '-5'], $this->allowed());
        [, $text] = $this->p->parse(['x_nilai' => '1.500.000'], $this->allowed());

        $this->assertStringContainsString('x_nilai: harus angka 0 atau lebih', $negative[0]);
        $this->assertStringContainsString('x_nilai: harus angka 0 atau lebih', $text[0]);
    }

    public function test_kolom_yang_tidak_berlaku_ditolak(): void
    {
        [$attrs, $errors] = $this->p->parse(['y_nilai' => '10'], $this->allowed());

        $this->assertSame([], $attrs);
        $this->assertSame(['y_nilai: kolom ini tidak berlaku untuk orang ini.'], $errors);
    }

    public function test_satu_error_tidak_menghilangkan_yang_lain(): void
    {
        [$attrs, $errors] = $this->p->parse(['x_nilai' => '10', 'x_target' => 'abc'], $this->allowed());

        $this->assertCount(1, $errors);
        $this->assertEquals([5 => ['actual' => 10.0]], $attrs);
    }
}
