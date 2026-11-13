<?php

namespace Tests\Unit;

use App\Services\Daily\ReportDayResolver;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class ReportDayResolverTest extends TestCase
{
    private const TZ = 'Asia/Makassar'; // UTC+8

    public function test_tanggal_lokal_mengikuti_zona(): void
    {
        $r = new ReportDayResolver();

        // 15:59 UTC = 23:59 Makassar, masih tanggal 3
        $this->assertSame('2026-11-03', $r->localDate(Carbon::create(2026, 11, 3, 15, 59, 0, 'UTC'), self::TZ));
        // 16:00 UTC = 00:00 Makassar, sudah tanggal 4
        $this->assertSame('2026-11-04', $r->localDate(Carbon::create(2026, 11, 3, 16, 0, 0, 'UTC'), self::TZ));
    }

    public function test_edit_hanya_di_hari_yang_sama(): void
    {
        $r = new ReportDayResolver();
        $now = Carbon::create(2026, 11, 3, 16, 30, 0, 'UTC'); // 00:30 tanggal 4 di Makassar

        $this->assertFalse($r->canEdit('2026-11-03', $now, self::TZ));
        $this->assertTrue($r->canEdit('2026-11-04', $now, self::TZ));
    }

    public function test_sisa_detik_sampai_tutup(): void
    {
        $r = new ReportDayResolver();

        $this->assertSame(60, $r->secondsUntilClose(Carbon::create(2026, 11, 3, 15, 59, 0, 'UTC'), self::TZ));
        $this->assertSame(86400, $r->secondsUntilClose(Carbon::create(2026, 11, 3, 16, 0, 0, 'UTC'), self::TZ));
    }

    public function test_input_tidak_berubah(): void
    {
        $r = new ReportDayResolver();
        $now = Carbon::create(2026, 11, 3, 16, 0, 0, 'UTC');

        $r->localDate($now, self::TZ);

        $this->assertSame('UTC', $now->getTimezone()->getName());
    }
}
