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
 * A person's project assignments, from the Person details page. The Manager flag is
 * what makes a person a manager of a project.
 */
class PersonAssignmentController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function store(Request $request, User $person): RedirectResponse
    {
        Gate::authorize('view', $person);

        $data = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')->whereNull('parent_id')->whereNull('deleted_at')],
            'is_manager' => ['sometimes', 'boolean'],
        ]);

        $project = Project::findOrFail($data['project_id']);
        $isManager = (bool) ($data['is_manager'] ?? false);

        Gate::authorize('managePeople', $project);

        if ($isManager) {
            Gate::authorize('manageManagers', $project);
        }

        $person->projects()->syncWithoutDetaching([$project->getKey() => ['is_manager' => $isManager]]);

        return $this->done($request, $person, $project, ['assigned' => false], ['assigned' => true, 'manager' => $isManager], 'Assignment added.');
    }

    public function update(Request $request, User $person, Project $project): RedirectResponse
    {
        Gate::authorize('manageManagers', $project);

        $data = $request->validate(['is_manager' => ['required', 'boolean']]);

        $wasManager = $person->managedProjects()->whereKey($project->getKey())->exists();

        abort_unless($person->projects()->whereKey($project->getKey())->exists(), 404);

        $person->projects()->updateExistingPivot($project->getKey(), ['is_manager' => $data['is_manager']]);

        return $this->done($request, $person, $project, ['manager' => $wasManager], ['manager' => (bool) $data['is_manager']], 'Assignment saved.');
    }

    public function destroy(Request $request, User $person, Project $project): RedirectResponse
    {
        Gate::authorize('managePeople', $project);

        $wasManager = $person->managedProjects()->whereKey($project->getKey())->exists();

        $person->projects()->detach($project->getKey());

        return $this->done($request, $person, $project, ['assigned' => true, 'manager' => $wasManager], ['assigned' => false, 'manager' => false], 'Assignment removed.');
    }

    /**
     * @param  array<string, bool>  $before
     * @param  array<string, bool>  $after
     */
    private function done(Request $request, User $person, Project $project, array $before, array $after, string $message): RedirectResponse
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

        return to_route('people.show', $person);
    }
}
