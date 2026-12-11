<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Billability;
use App\Http\Requests\StoreActivityRequest;
use App\Http\Requests\UpdateActivityRequest;
use App\Models\Activity;
use App\Models\Project;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * The catalogue of activities, filtered by name, default billability and status.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Activity::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'billability' => ['nullable', Rule::enum(Billability::class)],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $activities = Activity::query()
            ->visibleTo($request->user())
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->whereRaw(
                "name like ? escape '!'",
                ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%'],
            ))
            ->when($filters['billability'] ?? null, fn ($query, $billability) => $query->where('default_billability', $billability))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->get();

        return Inertia::render('activities/index', [
            'activities' => $activities->map(fn (Activity $activity) => [
                'id' => $activity->getKey(),
                'name' => $activity->name,
                'billability' => $activity->default_billability->value,
                'billabilityLabel' => $activity->default_billability->label(),
                'isActive' => $activity->is_active,
                'isSystem' => $activity->is_system,
            ])->all(),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'billability' => $filters['billability'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
            'billabilities' => $this->billabilityOptions(),
            'canManage' => $request->user()->can('create', Activity::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Activity::class);

        return Inertia::render('activities/create', [
            'billabilities' => $this->billabilityOptions(),
        ]);
    }

    /**
     * Add an activity. It is not enabled on any project until a project enables it.
     */
    public function store(StoreActivityRequest $request): RedirectResponse
    {
        $activity = Activity::create($request->validated());

        $this->audit->record(
            $request->user(),
            AuditAction::ActivityAdded,
            $activity,
            $activity->name,
            null,
            $this->snapshot($activity),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Activity added.')]);

        return to_route('activities.show', $activity);
    }

    public function show(Activity $activity): Response
    {
        Gate::authorize('view', $activity);

        return Inertia::render('activities/show', [
            'activity' => [
                'id' => $activity->getKey(),
                'name' => $activity->name,
                'billability' => $activity->default_billability->value,
                'billabilityLabel' => $activity->default_billability->label(),
                'isActive' => $activity->is_active,
                'isSystem' => $activity->is_system,
                'canDeletePermanently' => $activity->canBeDeletedPermanently(),
            ],
            'projects' => $activity->projects()->orderBy('name')->get()->map(fn (Project $project) => [
                'id' => $project->getKey(),
                'name' => $project->name,
                'billing' => $activity->default_billability === Billability::NonBillable || ($project->pivot->is_billable !== null && ! $project->pivot->is_billable)
                    ? 'Non-billable'
                    : 'Billable',
            ])->all(),
            'billabilities' => $this->billabilityOptions(),
        ]);
    }

    /**
     * Save changes. Changing the default billability only applies to new entries.
     */
    public function update(UpdateActivityRequest $request, Activity $activity): RedirectResponse
    {
        $before = $this->snapshot($activity);

        $activity->update($request->validated());

        $after = $this->snapshot($activity);

        if ($before !== $after) {
            $this->audit->record(
                $request->user(),
                AuditAction::ActivityChanged,
                $activity,
                $activity->name,
                $before,
                $after,
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Activity saved.')]);

        return to_route('activities.show', $activity);
    }

    /**
     * Delete an activity for good. Only possible when no time was ever tracked with it,
     * which is checked again here, when the person confirms.
     */
    public function destroy(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('delete', $activity);

        if (! $activity->canBeDeletedPermanently()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Time has been tracked with this activity, so it can only be deactivated, not removed permanently.'),
            ]);

            return to_route('activities.show', $activity);
        }

        $before = $this->snapshot($activity);

        $activity->delete();

        $this->audit->record(
            $request->user(),
            AuditAction::ActivityDeleted,
            $activity,
            $activity->name,
            $before,
            null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Activity deleted.')]);

        return to_route('activities.index');
    }

    /**
     * @return array{name: string, default_billability: string, is_active: bool}
     */
    private function snapshot(Activity $activity): array
    {
        return [
            'name' => $activity->name,
            'default_billability' => $activity->default_billability->value,
            'is_active' => $activity->is_active,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function billabilityOptions(): array
    {
        return array_map(fn (Billability $billability) => [
            'value' => $billability->value,
            'label' => $billability->label(),
        ], Billability::cases());
    }
}
