<?php

namespace App\Services;

use App\Models\KpiResultSnapshot;
use App\Services\Scoring\KpiSnapshotMapper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class KpiSnapshotService2
{
    // public const ROLES = ['fo', 'manager', 'korwil'];
    public const ROLES = ['fo', 'manager', 'korwil', 'kadiv', 'staff'];

    public function __construct(
        private KpiReportPresenter $presenter,
        private KpiSnapshotMapper $mapper,
    ) {}

    public function exists(string $role, Carbon $month): bool
    {
        return KpiResultSnapshot::where('period_month', $month->toDateString())
            ->where('role', $role)->exists();
    }

    /** Laporan dari simpanan, atau null kalau role dan bulan ini belum final. */
    public function load(string $role, Carbon $month, ?int $branchId = null, ?array $userIds = null): ?array
    {
        $base = KpiResultSnapshot::where('period_month', $month->toDateString())->where('role', $role);

        if (! (clone $base)->exists()) {
            return null;
        }

        $records = (clone $base)
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->when($userIds !== null, fn($q) => $q->whereIn('user_id', $userIds))
            ->orderBy('user_name')
            ->get();

        $rows = $records->map(fn($r) => $this->mapper->fromRecord($r->toArray()))->all();

        return $this->mapper->buildReport($role, $month, $rows) + [
            'finalized_at' => (clone $base)->max('finalized_at')
                ? Carbon::parse((clone $base)->max('finalized_at'))
                : null,
        ];
    }

    /**
     * Membekukan semua role untuk bulan yang sudah lewat.
     *
     * @return array<string,?int> role => jumlah baris disimpan, null kalau sudah final (dilewati)
     */
    public function finalizeMonth(Carbon $month, int $by): array
    {
        if ($month->copy()->startOfMonth()->gte(now()->startOfMonth())) {
            throw new \DomainException('Bulan yang masih berjalan belum bisa difinalkan.');
        }

        $done = [];

        DB::transaction(function () use ($month, $by, &$done) {
            foreach (self::ROLES as $role) {
                if ($this->exists($role, $month)) {
                    $done[$role] = null;
                    continue;
                }

                $report = $this->presenter->build($role, $month, null);

                foreach ($report['rows'] as $row) {
                    if (isset($row['composition']) && $row['composition']['total'] === null) {
                        throw new \DomainException('Komposisi, bobot atau data KPI belum lengkap untuk ' . $row['user']->name . '.');
                    }
                    KpiResultSnapshot::create($this->mapper->toRecord($row) + [
                        'period_month' => $month->toDateString(),
                        'role'         => $role,
                        'finalized_by' => $by,
                        'finalized_at' => now(),
                    ]);
                }

                $done[$role] = count($report['rows']);
            }
        });

        return $done;
    }

    /** Membuka final: menghapus simpanan bulan itu, halaman kembali menghitung langsung. */
    public function reopenMonth(Carbon $month): int
    {
        return KpiResultSnapshot::where('period_month', $month->toDateString())->delete();
    }
}
