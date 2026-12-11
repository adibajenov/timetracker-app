<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ProjectPolicy
{
    /**
     * Everyone signed in can open the list; what they see is limited by `visibleTo`.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * The Owner and Admins can open any project; a manager only the ones they manage, and for
     * any other project the page is "not found" so that its existence is not revealed. A
     * sub-project follows its parent. Plain users see the list only (a "not allowed" page).
     */
    public function view(User $user, Project $project): Response|bool
    {
        if ($this->canOpen($user, $project)) {
            return true;
        }

        return $user->managesAnyProject() ? Response::denyAsNotFound() : Response::deny();
    }

    private function canOpen(User $user, Project $project): bool
    {
        return $user->hasAdminAccess() || $user->isManagerOf($project);
    }

    public function create(User $user): bool
    {
        return $user->hasAdminAccess();
    }

    /**
     * Name and Active switch. The built-in Internal project is locked.
     */
    public function update(User $user, Project $project): bool
    {
        return ! $project->is_system && $this->canOpen($user, $project);
    }

    /**
     * The list of managers is changed by the Owner and Admins only.
     */
    public function manageManagers(User $user, Project $project): bool
    {
        return $user->hasAdminAccess() && ! $project->is_system && ! $project->isSubProject();
    }

    /**
     * The people on a project. Everyone is on Internal automatically, so it is locked.
     */
    public function managePeople(User $user, Project $project): bool
    {
        return ! $project->is_system && ! $project->isSubProject() && $this->canOpen($user, $project);
    }

    /**
     * Sub-projects are added and changed on the parent project. Internal has no managers, so
     * only the Owner and Admins can manage its sub-projects.
     */
    public function manageSubProjects(User $user, Project $project): bool
    {
        return ! $project->isSubProject() && $this->canOpen($user, $project);
    }

    /**
     * Which activities a project uses. Only the Owner and Admins can change them on Internal.
     */
    public function manageActivities(User $user, Project $project): bool
    {
        if ($project->isSubProject()) {
            return false;
        }

        return $project->is_system ? $user->hasAdminAccess() : $this->canOpen($user, $project);
    }

    /**
     * Deleting (hiding) or permanently deleting a project. Sub-projects are deleted by
     * whoever manages their parent.
     */
    public function delete(User $user, Project $project): bool
    {
        if ($project->isSubProject()) {
            return $this->canOpen($user, $project);
        }

        return $user->hasAdminAccess() && ! $project->is_system;
    }
}
