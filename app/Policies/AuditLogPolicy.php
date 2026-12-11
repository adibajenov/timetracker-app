<?php

namespace App\Policies;

use App\Models\User;

class AuditLogPolicy
{
    /**
     * Only the Owner and Admins can read the audit log.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAdminAccess();
    }

    public function view(User $user): bool
    {
        return $user->hasAdminAccess();
    }
}
