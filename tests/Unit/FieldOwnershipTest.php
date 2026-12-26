<?php

namespace Tests\Unit;

use App\Services\Template\FieldOwnership;
use PHPUnit\Framework\TestCase;

class FieldOwnershipTest extends TestCase
{
    private function make(array $aliases = []): FieldOwnership
    {
        return new FieldOwnership(
            [1 => 'bisnis', 2 => 'finance', 3 => 'penjualan', 4 => 'hr'],
            $aliases,
            ['bisnis', 'hr', 'finance', 'operasional'],
            ['marketing' => 'bisnis', 'keuangan' => 'finance']
        );
    }

    public function test_kunci_pemilik(): void
    {
        $o = $this->make();

        $this->assertSame('bisnis', $o->ownerKey(1));
        $this->assertNull($o->ownerKey(3));      // penjualan bukan divisi penilaian
        $this->assertNull($o->ownerKey(null));
        $this->assertNull($o->ownerKey(99));
        $this->assertSame('bisnis', $this->make(['penjualan' => 'bisnis'])->ownerKey(3));
    }

    public function test_urutan_divisi_penilaian(): void
    {
        $o = $this->make();

        $this->assertSame('hr', $o->scoringDivision('hr', 2, 'keuangan'));     // pilihan eksplisit menang
        $this->assertSame('finance', $o->scoringDivision(null, 2, 'marketing')); // lalu pemilik
        $this->assertSame('bisnis', $o->scoringDivision(null, 3, 'marketing'));  // pemilik bukan penilaian, jatuh ke kategori
        $this->assertSame('finance', $o->scoringDivision(null, null, 'keuangan'));
        $this->assertNull($o->scoringDivision(null, null, 'lain'));
    }

    public function test_tampil_di_template_role(): void
    {
        $o = $this->make();

        $this->assertTrue($o->listedInTemplate(null, 2, 'marketing', 'finance'));
        $this->assertFalse($o->listedInTemplate(null, 2, 'marketing', 'bisnis'));
        $this->assertFalse($o->listedInTemplate(null, 3, 'marketing', 'bisnis'));  // milik penjualan, tidak tampil di mana pun
        $this->assertTrue($o->listedInTemplate(null, null, 'marketing', 'bisnis')); // Umum mengikuti kategori
        $this->assertFalse($o->listedInTemplate('hr', 2, 'keuangan', 'hr'));       // pemilik yang menentukan
    }

    public function test_dipilih_di_template_per_orang(): void
    {
        $o = $this->make();

        $this->assertTrue($o->selectableForPerson(null, 5));
        $this->assertTrue($o->selectableForPerson(2, 2));
        $this->assertFalse($o->selectableForPerson(2, 4));
        $this->assertFalse($o->selectableForPerson(2, null));
        $this->assertTrue($o->selectableForPerson(2, 4, true)); // item yang sudah terpasang tetap tampil
    }

    public function test_hak_kelola_dan_lihat(): void
    {
        $o = $this->make();

        $this->assertTrue($o->canManage(true, null, 2));
        $this->assertTrue($o->canManage(false, 2, 2));
        $this->assertFalse($o->canManage(false, 2, 4));
        $this->assertFalse($o->canManage(false, 2, null)); // Umum hanya superadmin
        $this->assertFalse($o->canManage(false, null, 2));

        $this->assertTrue($o->canSee(false, 2, null));
        $this->assertTrue($o->canSee(false, 2, 2));
        $this->assertFalse($o->canSee(false, 2, 4));
    }
}
