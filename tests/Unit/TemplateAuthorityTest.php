<?php

namespace Tests\Unit;

use App\Services\Template\TemplateAuthority;
use PHPUnit\Framework\TestCase;

class TemplateAuthorityTest extends TestCase
{
    private TemplateAuthority $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = new TemplateAuthority([
            'staff' => ['kadiv'],
            'kadiv' => ['direktur_utama', 'direktur_bisnis', 'direktur_operasional'],
        ]);
    }

    public function test_jenis_subjek_dari_role(): void
    {
        $this->assertSame('staff', $this->a->kindOf(['finance', 'staff']));
        $this->assertSame('kadiv', $this->a->kindOf(['marketing', 'kadiv']));
        $this->assertNull($this->a->kindOf(['fo']));
        $this->assertSame('kadiv', $this->a->kindOf(['staff', 'kadiv']));
    }

    public function test_kadiv_menyusun_staf_divisinya_sendiri(): void
    {
        $this->assertTrue($this->a->canManage(['finance', 'kadiv'], 6, 'staff', 6));
    }

    public function test_kadiv_tidak_menyusun_staf_divisi_lain(): void
    {
        $this->assertFalse($this->a->canManage(['finance', 'kadiv'], 6, 'staff', 7));
    }

    public function test_kadiv_tanpa_divisi_tidak_bisa(): void
    {
        $this->assertFalse($this->a->canManage(['kadiv'], null, 'staff', null));
        $this->assertFalse($this->a->canManage(['kadiv'], null, 'staff', 6));
    }

    public function test_staf_tidak_menyusun_siapa_pun(): void
    {
        $this->assertFalse($this->a->canManage(['staff'], 6, 'staff', 6));
        $this->assertFalse($this->a->canManage(['staff'], 6, 'kadiv', 6));
    }

    public function test_direktur_menyusun_kadiv_tapi_bukan_staf(): void
    {
        foreach (['direktur_utama', 'direktur_bisnis', 'direktur_operasional'] as $role) {
            $this->assertTrue($this->a->canManage([$role], null, 'kadiv', 6));
            $this->assertFalse($this->a->canManage([$role], null, 'staff', 6));
        }
    }

    public function test_kadiv_tidak_menyusun_kadiv(): void
    {
        $this->assertFalse($this->a->canManage(['kadiv'], 6, 'kadiv', 6));
    }

    public function test_superadmin_menyusun_semuanya(): void
    {
        $this->assertTrue($this->a->canManage(['superadmin'], null, 'staff', 6));
        $this->assertTrue($this->a->canManage(['superadmin'], null, 'kadiv', 6));
    }
}
