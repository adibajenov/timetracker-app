<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Who is on a project, and who manages it (the Manager flag on the assignment).
 */
class ProjectAssignmentController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function storeManager(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('manageManagers', $project);

        $person = $this->person($request);

        $project->people()->syncWithoutDetaching([$person->getKey() => ['is_manager' => true]]);
        $project->people()->updateExistingPivot($person->getKey(), ['is_manager' => true]);

        return $this->done($request, $project, $person, ['manager' => false], ['manager' => true], 'Manager added.');
    }

    public function destroyManager(Request $request, Project $project, User $user): RedirectResponse
    {
        Gate::authorize('manageManagers', $project);

        $project->people()->updateExistingPivot($user->getKey(), ['is_manager' => false]);

        return $this->done($request, $project, $user, ['manager' => true], ['manager' => false], 'Manager removed.');
    }

    public function storePerson(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('managePeople', $project);

        $person = $this->person($request);

        $project->people()->syncWithoutDetaching([$person->getKey() => ['is_manager' => false]]);

        return $this->done($request, $project, $person, ['assigned' => false], ['assigned' => true], 'Person added.');
    }

    public function destroyPerson(Request $request, Project $project, User $user): RedirectResponse
    {
        Gate::authorize('managePeople', $project);

        $wasManager = $project->managers()->whereKey($user->getKey())->exists();

        $project->people()->detach($user->getKey());

        return $this->done(
            $request,
            $project,
            $user,
            ['assigned' => true, 'manager' => $wasManager],
            ['assigned' => false, 'manager' => false],
            'Person removed.',
        );
    }

    private function person(Request $request): User
    {
        $data = $request->validate(['user_id' => ['required', 'integer', Rule::exists('users', 'id')]]);

        return User::findOrFail($data['user_id']);
    }

    /**
     * @param  array<string, bool>  $before
     * @param  array<string, bool>  $after
     */
    private function done(Request $request, Project $project, User $person, array $before, array $after, string $message): RedirectResponse
    {
        $this->audit->record(
            $request->user(),
            AuditAction::AssignmentChanged,
            $project,
            sprintf('%s on %s', $person->name, $project->name),
            $before,
            $after,
            $person,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('projects.show', $project);
    }
}
