<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Part B2 — Aturan siapa-boleh-assign-Tugas-KPI-ke-siapa (§3).
 *
 * PENTING: service ini CUMA dipakai untuk Tugas KPI (has_weight=true).
 * Tugas Tambahan (self-record, §6) TIDAK lewat sini — assignee-nya
 * selalu = pembuatnya sendiri, gak butuh cek hierarki apapun. Controller
 * yang bikin Tugas Tambahan harus skip pemanggilan service ini sama sekali.
 */
class TaskAssignmentPermissionService
{
    private const TOP_TIER_ROLES = [
        'ketua',
        'direktur_utama',
        'direktur_bisnis',
        'direktur_operasional',
    ];

    /**
     * Cek apakah $assigner boleh assign Tugas KPI ke $assignee.
     */
    public function canAssign(User $assigner, User $assignee, ?\Carbon\Carbon $month = null, ?int $division = null): bool
    {
        if ($assigner->hasRole('superadmin')) {
            return true;
        }

        // Ketua/Direktur (siapapun, setara) -> Kadiv atau Korwil
        if ($assigner->hasAnyRole(self::TOP_TIER_ROLES)) {
            return $assignee->hasRole('kadiv') || $assignee->hasRole('korwil');
        }

        if ($assigner->hasRole('kadiv')) {
            if (!$assigner->division_id) return false;
            return $assignee->hasAnyRole(['fo', 'manager', 'korwil'])
                || ($assignee->hasRole('staff') && $assigner->division_id === $assignee->division_id);
        }

        $delegations = app(TaskDelegationService::class);
        if ($delegations->isDelegate($assigner) && $month && $division) {
            return $delegations->grants($assigner, $month)->where('division_id', $division)->exists()
                && $delegations->foQuery($assigner)->whereKey($assignee->id)->exists();
        }

        // AM (manager biasa, bukan Korwil), Staff, FO, dan role lainnya:
        // TIDAK BOLEH assign Tugas KPI ke siapapun.
        return false;
    }

    /**
     * Alasan penolakan yang informatif, buat ditampilkan di UI kalau
     * canAssign() balikin false.
     */
    public function denialReason(User $assigner, User $assignee): ?string
    {
        if ($this->canAssign($assigner, $assignee)) {
            return null;
        }

        if ($assigner->hasRole('kadiv')) {
            if (! $assignee->hasRole('staff')) {
                return 'Kadiv dapat memberikan tugas divisinya kepada FO, AM, Korwil, dan Staff divisinya.';
            }

            return 'Staff ini berbeda divisi — Kadiv hanya boleh assign ke Staff di divisi yang sama.';
        }

        if ($assigner->hasRole('korwil')) return 'Tugas KPI dikelola Kadiv masing-masing divisi.';

        if ($assigner->hasAnyRole(self::TOP_TIER_ROLES)) {
            return 'Ketua/Direktur hanya boleh assign Tugas KPI ke Kadiv atau Korwil.';
        }

        return 'Role Anda tidak memiliki izin untuk assign Tugas KPI ke siapapun.';
    }

    /**
     * Query dasar buat dropdown/checklist "pilih assignee" di form bikin
     * tugas — sudah difilter sesuai role $assigner. UI tinggal tambah
     * ->whereNotIn('id', $excludedIds) sendiri buat fitur "exclude" (§5).
     */
    public function eligibleAssignees(User $assigner, ?\Carbon\Carbon $month = null, ?int $division = null): Builder
    {
        if ($assigner->hasRole('superadmin')) {
            return User::query();
        }

        if ($assigner->hasAnyRole(self::TOP_TIER_ROLES)) {
            return User::role(['kadiv', 'korwil']);
        }

        if ($assigner->hasRole('kadiv')) {
            return User::where('is_active', true)->where(fn($q) => $q->role(['fo', 'manager', 'korwil'])->orWhere(fn($q) => $q->role('staff')->where('division_id', $assigner->division_id)));
        }

        $delegations = app(TaskDelegationService::class);
        if ($delegations->isDelegate($assigner)) {
            $grants = $delegations->grants($assigner, $month);
            if ($division) $grants->where('division_id', $division);
            return $grants->exists() ? $delegations->foQuery($assigner) : User::whereRaw('1=0');
        }

        // Role tanpa hak assign sama sekali -> query kosong
        return User::whereRaw('1 = 0');
    }
}
