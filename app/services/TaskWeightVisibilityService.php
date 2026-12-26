<?php

namespace App\Services;

use App\Models\User;

class TaskWeightVisibilityService
{
    public function canView(?User $user): bool
    {
        if (! $user) {
            return true;
        }

        if ($user->hasAnyRole(array_merge(KpiVisibilityService::FULL_ACCESS_ROLES, ['kadiv', 'korwil']))) {
            return true;
        }

        return ! in_array(app(KpiCompositionService::class)->role($user), ['fo', 'manager'], true);
    }
}
