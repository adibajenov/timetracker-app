<?php

namespace App\Policies;

use App\Models\User;

class OutgoingEmailPolicy
{
    /**
     * Only the Owner and Admins can read the outgoing emails.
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
