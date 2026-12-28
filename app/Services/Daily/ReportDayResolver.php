<?php

namespace App\Services\Daily;

use Carbon\Carbon;

/** Menentukan "hari ini" dan batas edit. Tidak menyentuh zona waktu aplikasi. */
final class ReportDayResolver
{
    public function localDate(Carbon $now, string $timezone): string
    {
        return $now->copy()->setTimezone($timezone)->toDateString();
    }

    /** Edit hanya di hari yang sama menurut zona orangnya. */
    public function canEdit(string $reportDate, Carbon $now, string $timezone): bool
    {
        return $reportDate === $this->localDate($now, $timezone);
    }

    public function secondsUntilClose(Carbon $now, string $timezone): int
    {
        $local = $now->copy()->setTimezone($timezone);
        $end = $local->copy()->addDay()->startOfDay();

        return max(0, $end->getTimestamp() - $local->getTimestamp());
    }
}
