<?php

namespace App\Services;

use App\Models\PeriodWorkingDay;
use App\Models\RoleDailyReport;
use App\Models\User;
use App\Services\Daily\AttendanceCalculator;
use Carbon\Carbon;

class KpiAttendanceLoader
{
    public function __construct(
        private RoleDailyReportService $reports,
        private AttendanceCalculator $calculator,
    ) {}

    /**
     * Kepatuhan per user untuk satu bulan.
     *
     * @param array<int,int> $userIds
     * @return array<int,array{value:float,target:?float,actual:null}>
     */
    public function forUsers(array $userIds, Carbon $month): array
    {
        if (empty($userIds)) {
            return [];
        }

        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();

        $workdays = PeriodWorkingDay::whereBetween('tanggal', [$start, $end])
            ->pluck('tanggal')
            ->map(fn($d) => $d->format('Y-m-d'))
            ->all();

        $datesByUser = RoleDailyReport::whereIn('user_id', $userIds)
            ->whereBetween('report_date', [$start, $end])
            ->get(['user_id', 'report_date'])
            ->groupBy('user_id')
            ->map(fn($rows) => $rows->map(fn($r) => $r->report_date->format('Y-m-d'))->all());

        $users = User::whereIn('id', $userIds)->get()->keyBy('id');
        $result = [];

        foreach ($userIds as $id) {
            $user = $users->get($id);
            $today = $user ? $this->reports->today($user) : now()->toDateString();

            $result[$id] = $this->calculator->toEntry(
                $this->calculator->compute($workdays, $datesByUser->get($id, []), $today)
            );
        }

        return $result;
    }
}
