<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class SettingPolicy
{
    /**
     * Only the Owner and Admins can view or change the global settings.
     */
    public function manage(User $user): bool
    {
        return $user->hasAdminAccess();
    }

    /**
     * Only the Owner can wipe the demo and test data.
     */
    public function resetDatabase(User $user): bool
    {
        return $user->role === UserRole::Owner;
    }
}
