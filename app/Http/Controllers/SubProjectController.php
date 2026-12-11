<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\SubProjectRequest;
use App\Models\Project;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sub-projects stay one level deep and have only a name and an Active switch.
 */
class SubProjectController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function store(SubProjectRequest $request, Project $project): RedirectResponse
    {
        $sub = $project->subProjects()->create([
            'name' => $request->validated('name'),
            'is_active' => $request->validated('is_active', true),
        ]);

        $this->audit->record(
            $request->user(),
            AuditAction::ProjectAdded,
            $sub,
            $this->summary($sub),
            null,
            ['name' => $sub->name, 'is_active' => $sub->is_active],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sub-project added.')]);

        return to_route('projects.show', $project);
    }

    public function show(Project $project, Project $subProject): Response
    {
        Gate::authorize('view', $subProject);

        return Inertia::render('projects/sub-project', [
            'project' => ['id' => $project->getKey(), 'name' => $project->name],
            'subProject' => [
                'id' => $subProject->getKey(),
                'name' => $subProject->name,
                'isActive' => $subProject->is_active,
            ],
        ]);
    }

    public function update(SubProjectRequest $request, Project $project, Project $subProject): RedirectResponse
    {
        $before = ['name' => $subProject->name, 'is_active' => $subProject->is_active];

        $subProject->update($request->validated());

        $after = ['name' => $subProject->name, 'is_active' => $subProject->is_active];

        if ($before !== $after) {
            $this->audit->record($request->user(), AuditAction::ProjectChanged, $subProject, $this->summary($subProject), $before, $after);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sub-project saved.')]);

        return to_route('projects.show', $project);
    }

    public function destroy(Request $request, Project $project, Project $subProject): RedirectResponse
    {
        Gate::authorize('delete', $subProject);

        $before = ['name' => $subProject->name, 'is_active' => $subProject->is_active];

        $subProject->delete();

        $this->audit->record($request->user(), AuditAction::ProjectDeleted, $subProject, $this->summary($subProject), $before, null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sub-project deleted.')]);

        return to_route('projects.show', $project);
    }

    public function forceDestroy(Request $request, Project $project, Project $subProject): RedirectResponse
    {
        Gate::authorize('delete', $subProject);

        if (! $subProject->canBeDeletedPermanently()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Time has been tracked on this sub-project, so it can only be deleted (hidden), not removed permanently.'),
            ]);

            return to_route('projects.show', $project);
        }

        $before = ['name' => $subProject->name, 'is_active' => $subProject->is_active];

        $subProject->forceDelete();

        $this->audit->record($request->user(), AuditAction::ProjectDeletedPermanently, $subProject, $this->summary($subProject), $before, null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sub-project deleted permanently.')]);

        return to_route('projects.show', $project);
    }

    private function summary(Project $sub): string
    {
        return sprintf('%s › %s', $sub->parent?->name, $sub->name);
    }
}
