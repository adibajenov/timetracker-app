<?php

namespace App\Policies;

use App\Models\TimeEntry;
use App\Models\User;

class TimeEntryPolicy
{
    /**
     * Changing and deleting an entry follows who may manage the person's time.
     */
    public function update(User $user, TimeEntry $entry): bool
    {
        return $user->can('manageTime', $entry->user);
    }

    public function delete(User $user, TimeEntry $entry): bool
    {
        return $user->can('manageTime', $entry->user);
    }
}
