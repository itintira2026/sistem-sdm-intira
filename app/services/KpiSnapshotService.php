<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\User;
use App\Models\UserMonthlyKpi;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Part B7 — Lazy snapshot KPI (§11). Tanpa cron job — dihitung PAS
 * halaman dibuka, disimpan, dibaca dari situ untuk pembukaan selanjutnya.
 *
 * ASUMSI yang perlu dicek: rollup bulanan (getOrCalculateMonthly) ngambil
 * task_assignee yang task-nya period_end JATUH DI BULAN itu — jadi kalau
 * ada tugas daily_split yang periodenya lintas bulan (misal 25 Agustus -
 * 24 September), dia dihitung masuk KPI bulan September (bulan
 * period_end-nya), bukan Agustus. Dokumen asli gak nentuin aturan ini
 * secara eksplisit, jadi ini interpretasi saya — kasih tahu kalau
 * maunya beda (misal: dipecah proporsional per bulan).
 *
 * DIKONFIRMASI OK oleh user, DENGAN SYARAT: nanti di halaman "KPI Saya"
 * (Grup E2), setiap baris tugas yang masuk rollup bulanan WAJIB nampilin
 * rentang period_start-period_end aslinya (misal "25 Agu - 24 Sep"),
 * bukan cuma angka persentase doang — biar jelas kenapa tugas lintas
 * bulan itu masuk hitungan bulan tertentu. JANGAN LUPA pas bangun E2.
 */
class KpiSnapshotService
{
    public function __construct(
        private TaskProgressService $progressService
    ) {}

    /**
     * Snapshot per task_assignee. Kalau periode task belum lewat,
     * hitung LIVE tanpa disimpan permanen (biar tetap update real-time
     * selama masih berjalan, sesuai §7).
     */
    // public function getOrCalculateAssignee(TaskAssignee $assignee): float
    // {
    //     if ($assignee->finalized_at !== null) {
    //         return (float) $assignee->final_percentage;
    //     }

    //     $task = $assignee->task;

    //     if (! $this->isPeriodOver($task)) {
    //         return $this->progressService->currentPercentage($assignee);
    //     }

    //     $percentage = $this->progressService->currentPercentage($assignee);

    //     $assignee->update([
    //         'final_percentage' => $percentage,
    //         'finalized_at' => now(),
    //     ]);

    //     return $percentage;
    // }

    /**
     * Rollup bulanan per orang — dari semua task_assignee BERBOBOT
     * miliknya yang period_end jatuh di bulan/tahun tsb.
     */
    // public function getOrCalculateMonthly(User $user, int $month, int $year): UserMonthlyKpi
    // {
    //     $existing = UserMonthlyKpi::where('user_id', $user->id)
    //         ->where('month', $month)
    //         ->where('year', $year)
    //         ->first();

    //     if ($existing && $existing->finalized_at !== null) {
    //         return $existing;
    //     }

    //     $total = $this->calculateMonthlyTotal($user, $month, $year);

    //     return UserMonthlyKpi::updateOrCreate(
    //         ['user_id' => $user->id, 'month' => $month, 'year' => $year],
    //         ['total_percentage' => $total, 'finalized_at' => now()]
    //     );
    // }

    public function getOrCalculateAssignee(TaskAssignee $assignee): float
    {
        if ($assignee->finalized_at !== null) {
            return (float) $assignee->final_percentage; // freeze mutasi, tetap dipertahankan
        }

        return $this->progressService->currentPercentage($assignee);
    }

    public function getOrCalculateMonthly(User $user, int $month, int $year): UserMonthlyKpi
    {
        $total = $this->calculateMonthlyTotal($user, $month, $year);

        return UserMonthlyKpi::updateOrCreate(
            ['user_id' => $user->id, 'month' => $month, 'year' => $year],
            ['total_percentage' => $total, 'finalized_at' => null]
        );
    }

    /** Calculate a page of users from shared task, report, calendar, and settings queries. */
    public function getOrCalculateMonthlyForUsers(Collection $users, int $month, int $year): Collection
    {
        if ($users->isEmpty()) {
            return collect();
        }

        $period = Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = $period->copy()->endOfMonth()->endOfDay();
        $userIds = $users->pluck('id')->all();
        $compositionService = app(KpiCompositionService::class);
        $subjects = $users->mapWithKeys(function (User $user) use ($compositionService) {
            $role = $compositionService->role($user);

            return [$user->id => ['role' => $role, 'key' => $role ? $compositionService->subject($role, $user) : null]];
        });
        $settingsBySubject = $compositionService->settingsForUsers($subjects, $period);

        $assignmentsByUser = TaskAssignee::with(['task.division'])
            ->whereIn('user_id', $userIds)
            ->whereNull('finalized_at')
            ->whereHas('task', fn ($query) => $query->where('has_weight', true)
                ->where('status', 'active')
                ->whereBetween('period_end', [$period->copy()->startOfDay(), $endOfMonth]))
            ->get()->groupBy('user_id');
        $allAssignments = $assignmentsByUser->flatten(1);
        $progress = $this->progressService->currentPercentagesFor($allAssignments);

        $timestamp = now();
        $upserts = [];

        foreach ($users as $user) {
            $subject = $subjects[$user->id];
            $assignments = $assignmentsByUser->get($user->id, collect());
            $settings = $subject['key'] ? $settingsBySubject->get($subject['key'], collect()) : collect();

            if ($subject['role'] && $settings->isNotEmpty()) {
                $total = $compositionService->taskScoreForUser(
                    $user,
                    $subject['role'],
                    $settings,
                    $assignments,
                    $progress['percentages'],
                    $progress['pending'],
                );
                $total = ($total ?? 0) * 100;
            } else {
                $totalWeighted = 0.0;
                foreach ($assignments as $assignee) {
                    $totalWeighted += ($progress['percentages'][$assignee->id] ?? 0) * (float) ($assignee->weight_percent ?? 0) / 100;
                }
                $total = round($totalWeighted, 2);
            }

            $upserts[] = [
                'user_id' => $user->id,
                'month' => $month,
                'year' => $year,
                'total_percentage' => $total,
                'finalized_at' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        UserMonthlyKpi::upsert($upserts, ['user_id', 'month', 'year'], ['total_percentage', 'finalized_at', 'updated_at']);

        return UserMonthlyKpi::whereIn('user_id', $userIds)
            ->where('month', $month)->where('year', $year)->get()->keyBy('user_id');
    }

    private function calculateMonthlyTotal(User $user, int $month, int $year): float
    {
        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth()->endOfDay();

        // Existing task-only team screens must use the corrected basket, not sum
        // original division weights (which need not add up to 100 across divisions).
        $compositions = app(KpiCompositionService::class);
        $role = $compositions->role($user);
        if ($role && $compositions->settings($compositions->subject($role, $user), $startOfMonth)->isNotEmpty()) {
            $result = $compositions->forUser($user, $role, $startOfMonth, ['divisions' => []]);
            return ($result['task'] ?? 0) * 100;
        }

        $assignees = TaskAssignee::with('task')
            ->where('user_id', $user->id)
            ->whereNull('finalized_at')   // ⬅️ tambahan: exclude yang sudah di-lock/superseded
            ->whereHas('task', function ($q) use ($startOfMonth, $endOfMonth) {
                $q->where('has_weight', true)
                    ->where('status', 'active')   // ⬅️ tambahan: samakan dengan TaskWeightService
                    ->whereBetween('period_end', [$startOfMonth->copy()->startOfDay(), $endOfMonth]);
            })
            ->get();

        if ($assignees->isEmpty()) {
            return 0.0;
        }

        $totalWeighted = 0.0;

        foreach ($assignees as $assignee) {
            $percentage = $this->getOrCalculateAssignee($assignee);
            $weight = (float) ($assignee->weight_percent ?? 0);
            $totalWeighted += ($percentage * $weight / 100);
        }

        return round($totalWeighted, 2);
    }

    /**
     * Superadmin mengoreksi data yang sudah ke-snapshot -> hitung ulang
     * paksa (§11: "Superadmin mengoreksi data yang sudah kesnapshot ->
     * otomatis hitung ulang").
     */
    public function recalculateAssignee(TaskAssignee $assignee): float
    {
        $assignee->update(['final_percentage' => null, 'finalized_at' => null]);

        return $this->getOrCalculateAssignee($assignee->fresh());
    }

    public function recalculateMonthly(User $user, int $month, int $year): UserMonthlyKpi
    {
        UserMonthlyKpi::where('user_id', $user->id)
            ->where('month', $month)
            ->where('year', $year)
            ->update(['finalized_at' => null]);

        return $this->getOrCalculateMonthly($user, $month, $year);
    }

    /**
     * Tombol "Hitung Ulang Sekarang" Superadmin (§11, opsional) —
     * pre-warm cache untuk SEMUA orang yang punya tugas di bulan tsb.
     */
    public function prewarmMonth(int $month, int $year): int
    {
        $userIds = TaskAssignee::whereHas('task', function ($q) use ($month, $year) {
            $q->where('has_weight', true)
                ->whereMonth('period_end', $month)
                ->whereYear('period_end', $year);
        })->distinct()->pluck('user_id');

        foreach ($userIds as $userId) {
            $user = User::find($userId);

            if ($user) {
                $this->recalculateMonthly($user, $month, $year);
            }
        }

        return $userIds->count();
    }

    private function isPeriodOver(Task $task): bool
    {
        if (! $task->period_end) {
            return false;
        }

        return $task->period_end->lt(now()->startOfDay());
    }
}
