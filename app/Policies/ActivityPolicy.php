<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;

class ActivityPolicy
{
    /**
     * Everyone signed in can open the list; what they see is limited by `visibleTo`.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Only the Owner and Admins can open an activity.
     */
    public function view(User $user, Activity $activity): bool
    {
        return $user->hasAdminAccess();
    }

    public function create(User $user): bool
    {
        return $user->hasAdminAccess();
    }

    /**
     * The system activity (Legal Holiday) is locked.
     */
    public function update(User $user, Activity $activity): bool
    {
        return $user->hasAdminAccess() && ! $activity->is_system;
    }

    /**
     * Permanent delete: the system activity can never go, and time that was tracked
     * with an activity keeps it. The controller checks the time again on confirm.
     */
    public function delete(User $user, Activity $activity): bool
    {
        return $user->hasAdminAccess() && ! $activity->is_system;
    }
}
