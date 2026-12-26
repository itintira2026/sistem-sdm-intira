<?php

namespace App\Services;

use App\Models\Division;
use App\Models\Task;
use App\Models\TaskDelegation;
use App\Models\TaskStatusLog;
use App\Models\User;
use App\Support\TaskPeople;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskDelegationService
{
    public function isDelegate(User $actor): bool
    {
        return $actor->hasRole('korwil') && $actor->hasRole('manager') && ! $actor->hasAnyRole(['superadmin', 'kadiv', 'ketua', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional']);
    }

    public function divisionCodes(): array
    {
        $keys = array_keys(config('daily_report_fo.score_divisions', []));
        return array_unique(array_merge($keys, array_keys(array_filter(config('daily_report_fo.division_aliases', []), fn ($key) => in_array($key, $keys, true)))));
    }

    public function grants(User $actor, ?Carbon $month = null)
    {
        $query = TaskDelegation::where('korwil_id', $actor->id)->whereNull('revoked_at')->where('recipient_role', 'fo')
            ->where('period_month', '>=', now()->startOfMonth()->toDateString())
            ->whereHas('korwil', fn ($q) => $q->where('is_active', true)->role('korwil'))
            ->whereHas('division', fn ($q) => $q->whereIn('code', $this->divisionCodes()))
            ->whereHas('grantor', fn ($q) => $q->where('is_active', true)->role('kadiv')->whereColumn('users.division_id', 'task_delegations.division_id'));
        if ($month) $query->whereDate('period_month', $month->toDateString());
        if (! $this->isDelegate($actor) || ! $actor->is_active) $query->whereRaw('1=0');
        return $query;
    }

    public function foQuery(User $actor)
    {
        $branches = $actor->managedBranches()->select('branches.id');
        $query = User::where('is_active', true)->where('users.id', '!=', $actor->id)
            ->whereHas('branches', fn ($q) => $q->whereIn('branches.id', $branches));
        TaskPeople::filterRole($query, 'fo');
        return $query;
    }

    /** All writes use the same user -> grant -> branch assignment -> task lock order. */
    public function authorize(User $actor, Carbon $month, int $division, ?Collection $people = null, bool $lock = false): TaskDelegation
    {
        $month = $month->copy()->startOfMonth();
        if ($lock) {
            $issuerIds = TaskDelegation::where('korwil_id', $actor->id)->where('division_id', $division)->whereDate('period_month', $month->toDateString())->pluck('granted_by');
            User::whereIn('id', $issuerIds->merge([$actor->id])->merge($people?->pluck('id') ?? []))->orderBy('id')->lockForUpdate()->get();
            $actor = User::with('roles')->findOrFail($actor->id);
        }
        $query = $this->grants($actor, $month)->where('division_id', $division);
        if ($lock) $query->lockForUpdate();
        $grant = $query->first();
        abort_unless($grant, 403, 'Delegasi tidak aktif untuk divisi dan bulan ini.');
        if ($lock) DB::table('branch_users')->whereIn('user_id', collect([$actor->id])->merge($people?->pluck('id') ?? []))->orderBy('user_id')->orderBy('id')->lockForUpdate()->get();
        app(KpiCompositionService::class)->assertEditable($month);
        if ($people !== null) {
            abort_unless($this->foQuery($actor)->whereIn('users.id', $people->pluck('id'))->count() === $people->count(), 403,
                'Delegasi hanya untuk FO aktif di cabang yang Anda kelola.');
        }
        $code = Division::findOrFail($division)->code;
        $key = config('daily_report_fo.division_aliases.'.$code) ?? $code;
        $setting = \App\Models\KpiComposition::where('subject_key', 'role:fo')->whereDate('period_month', $month->toDateString())->where('division', $key);
        if ($lock) $setting->lockForUpdate();
        if (! $setting->first()) throw ValidationException::withMessages(['division_scope' => 'Kadiv perlu mengatur komposisi FO untuk divisi dan bulan ini terlebih dahulu.']);
        return $grant;
    }

    public function issue(User $actor, User $korwil, Carbon $month): TaskDelegation
    {
        return DB::transaction(function () use ($actor, $korwil, $month) {
            User::whereIn('id', [$actor->id, $korwil->id])->orderBy('id')->lockForUpdate()->get();
            $actor = $actor->fresh('roles'); $korwil = $korwil->fresh('roles');
            abort_unless($actor->is_active && $actor->hasRole('kadiv') && $actor->division_id
                && Division::whereKey($actor->division_id)->whereIn('code', $this->divisionCodes())->exists(), 403);
            abort_unless($korwil->is_active && $this->isDelegate($korwil) && $korwil->managedBranches()->exists(), 403, 'Pilih Korwil aktif yang memiliki cabang kelolaan.');
            abort_if($month->lt(now()->startOfMonth()), 403, 'Delegasi hanya untuk bulan berjalan atau mendatang.');
            app(KpiCompositionService::class)->assertEditable($month);
            $grant = TaskDelegation::where('korwil_id',$korwil->id)->where('division_id',$actor->division_id)->whereDate('period_month',$month->toDateString())->lockForUpdate()->first()
                ?? new TaskDelegation(['korwil_id'=>$korwil->id,'division_id'=>$actor->division_id,'period_month'=>$month->toDateString()]);
            $grant->revision = ($grant->revision ?? 0) + 1;
            $grant->fill(['granted_by' => $actor->id, 'recipient_role' => 'fo', 'revoked_at' => null, 'revoked_by' => null])->save();
            TaskStatusLog::record(null, null, 'delegation_granted', null, (string) $grant->id, $actor->id, 'Delegasi FO: divisi '.$actor->division_id.', bulan '.$month->format('Y-m').', Korwil #'.$korwil->id);
            return $grant;
        });
    }

    public function revoke(User $actor, TaskDelegation $grant): void
    {
        DB::transaction(function () use ($actor, $grant) {
            User::whereIn('id', [$actor->id, $grant->granted_by, $grant->korwil_id])->orderBy('id')->lockForUpdate()->get();
            $actor = $actor->fresh('roles'); $grant = TaskDelegation::whereKey($grant->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && ($actor->hasRole('superadmin') || ($actor->hasRole('kadiv') && (int) $actor->division_id === (int) $grant->division_id)), 403);
            if ($grant->revoked_at) return;
            $grant->update(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revision' => $grant->revision + 1]);
            TaskStatusLog::record(null, null, 'delegation_revoked', 'active', (string) $grant->id, $actor->id, 'Pencabutan delegasi FO; tugas dan laporan tetap tersimpan.');
        });
    }

    public function mayManageDelegatedTask(User $actor, Task $task): bool
    {
        return $task->task_delegation_id && ($actor->hasRole('superadmin') || ($actor->hasRole('kadiv') && (int) $actor->division_id === (int) $task->division_scope));
    }

    public function limitedCreator(User $actor, Task $task): bool
    {
        return $task->has_weight && ! $actor->hasRole('superadmin')
            && ($this->isDelegate($actor) || ($task->task_delegation_id && ! $this->mayManageDelegatedTask($actor, $task)));
    }
}
