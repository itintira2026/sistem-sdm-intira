<?php

namespace App\Services;

use App\Models\TaskDelegation;
use App\Models\TaskStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** Called inside account mutation transactions, after locking the user. */
class TaskAccountMutationService
{
    public function capture(User $user): array
    {
        $user = $user->fresh('roles');
        return ['role' => app(KpiCompositionService::class)->role($user), 'division' => $user->division_id, 'active' => $user->is_active, 'roles'=>$user->roles->pluck('name')->sort()->values()->all()];
    }

    public function sync(User $user, array $before): int
    {
        $after = $this->capture($user);
        $changed = $before['role'] !== $after['role'] || $before['division'] !== $after['division'];
        if ($changed || $before['roles'] !== $after['roles'] || ($before['active'] && ! $after['active'])) {
            $grants = TaskDelegation::whereNull('revoked_at')->where(fn ($q) => $q->where('korwil_id',$user->id)->orWhere('granted_by',$user->id))->orderBy('id')->lockForUpdate()->get();
            foreach ($grants as $grant) {
                $grant->update(['revoked_at'=>now(),'revoked_by'=>Auth::id(),'revision'=>$grant->revision+1]);
                TaskStatusLog::record(null,null,'delegation_revoked','active',(string)$grant->id,Auth::id(),'Perubahan jabatan/divisi atau penonaktifan akun #'.$user->id);
            }
        }
        // Branch-only moves keep tasks attached to the FO. Inactivity alone does not freeze reports.
        return $changed ? app(TaskMutationFreezeService::class)->freezeActiveTasksFor($user,'Perubahan role/divisi akun',true) : 0;
    }
}
