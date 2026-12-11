<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who can see and change people.
 */
class UserPolicy
{
    /**
     * The People menu: the Owner, Admins and managers. Users do not see it.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAdminAccess() || $user->managesAnyProject();
    }

    /**
     * The Owner and Admins open anyone; a manager opens the people on the projects they manage,
     * and anyone else is "not found" so that their existence is not revealed. Plain users get
     * a "not allowed" page.
     */
    public function view(User $user, User $person): Response|bool
    {
        if ($this->canOpen($user, $person)) {
            return true;
        }

        return $user->managesAnyProject() ? Response::denyAsNotFound() : Response::deny();
    }

    private function canOpen(User $user, User $person): bool
    {
        if ($user->hasAdminAccess()) {
            return true;
        }

        return $person->projects()
            ->whereIn('projects.id', $user->managedProjects()->select('projects.id'))
            ->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasAdminAccess();
    }

    /**
     * Name, email and role. The Owner account can only be changed by the Owner.
     */
    public function update(User $user, User $person): bool
    {
        return $user->hasAdminAccess() && ($person->role !== UserRole::Owner || $user->role === UserRole::Owner);
    }

    /**
     * Emailing a fresh password setup link.
     */
    public function sendInvitation(User $user, User $person): bool
    {
        return $user->hasAdminAccess();
    }

    /**
     * Only the Owner can delete a person, and never the Owner account or themselves.
     */
    public function delete(User $user, User $person): bool
    {
        return $user->role === UserRole::Owner
            && $person->role !== UserRole::Owner
            && ! $user->is($person);
    }

    /**
     * Everyone but the Owner opens their own timesheet; the Owner and Admins can open anyone's.
     * Managers cannot open other people's timesheets, even those of their own team. The Owner
     * does not track time, so nobody has a timesheet for the Owner.
     */
    public function viewTimesheet(User $user, User $person): bool
    {
        if ($person->role === UserRole::Owner) {
            return false;
        }

        return $user->is($person) || $user->hasAdminAccess();
    }

    /**
     * Adding, changing and deleting time follows the same rule. The month locks are checked
     * separately and apply to Admins too.
     */
    public function manageTime(User $user, User $person): bool
    {
        return $this->viewTimesheet($user, $person);
    }

    /**
     * Month approval: the Owner and Admins for anyone; a manager for the people on the
     * projects they manage and for themselves. Plain users never see it. The Owner's time does
     * not need approval, and neither do Admins, so they are never reviewed.
     */
    public function reviewMonth(User $user, User $person): Response|bool
    {
        if (! $person->isExpectedToTrackTime()) {
            return false;
        }

        if ($user->hasAdminAccess()) {
            return true;
        }

        if (! $user->managesAnyProject()) {
            return Response::deny();
        }

        return $user->is($person) || $this->canOpen($user, $person) ? true : Response::denyAsNotFound();
    }

    /**
     * Reminding a person to add their time: the Owner and Admins for anyone who is expected to
     * log time; a manager for the people on the projects they manage. Never for oneself.
     */
    public function remindMissingTime(User $user, User $person): bool
    {
        if ($user->is($person) || ! $person->isExpectedToTrackTime()) {
            return false;
        }

        return $user->hasAdminAccess() || ($user->managesAnyProject() && $this->canOpen($user, $person));
    }

    /**
     * Checking, asking about and marking off a person's long days: the same people as for
     * reminders (see remindMissingTime).
     */
    public function manageLongDay(User $user, User $person): bool
    {
        return $this->remindMissingTime($user, $person);
    }

    /**
     * Re-opening an approved month is for the Owner and Admins only (their own month included).
     */
    public function unapproveMonth(User $user, User $person): bool
    {
        return $user->hasAdminAccess();
    }
}
