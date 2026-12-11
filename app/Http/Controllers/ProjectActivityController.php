<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Billability;
use App\Models\Activity;
use App\Models\Project;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Which activities a project uses, and whether each is billable there.
 */
class ProjectActivityController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function update(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('manageActivities', $project);

        $data = $request->validate([
            'enabled' => ['array'],
            'enabled.*' => ['integer', Rule::exists('activities', 'id')->where('is_active', true)->where('is_system', false)],
            'billing' => ['array'],
            'billing.*' => [Rule::in(['billable', 'non_billable'])],
        ]);

        $before = $this->summary($project);

        $enabled = collect($data['enabled'] ?? [])->map(fn ($id) => (int) $id)->unique();
        $locked = Activity::where('default_billability', Billability::NonBillable)->pluck('id');

        $project->activities()->wherePivotIn(
            'activity_id',
            Activity::where('is_active', true)->where('is_system', false)->pluck('id'),
        )->detach();

        $project->activities()->attach($enabled->mapWithKeys(fn (int $id) => [
            $id => ['is_billable' => $locked->contains($id) ? null : match ($data['billing'][$id] ?? null) {
                'billable' => true,
                'non_billable' => false,
                default => null,
            }],
        ])->all());

        $after = $this->summary($project);

        if ($before !== $after) {
            $this->audit->record(
                $request->user(),
                AuditAction::ProjectChanged,
                $project,
                $project->name,
                ['activities' => $before],
                ['activities' => $after],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Activities saved.')]);

        return to_route('projects.show', $project);
    }

    /**
     * @return list<string>
     */
    private function summary(Project $project): array
    {
        return $project->activities()->orderBy('name')->get()->map(fn (Activity $activity) => sprintf(
            '%s (%s)',
            $activity->name,
            $activity->default_billability === Billability::NonBillable || ($activity->pivot->is_billable !== null && ! $activity->pivot->is_billable)
                ? 'Non-billable'
                : 'Billable',
        ))->all();
    }
}
