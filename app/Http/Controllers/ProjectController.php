<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Billability;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Activity;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * The projects with their sub-projects nested, filtered by name, status and manager.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Project::class);

        $user = $request->user();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'manager' => ['nullable', 'integer'],
        ]);

        $status = $filters['status'] ?? null;
        $search = $filters['q'] ?? null;
        $like = $search === null ? null : '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
        $isActive = fn ($query) => $query->when($status, fn ($inner) => $inner->where('is_active', $status === 'active'));

        $projects = Project::query()
            ->whereNull('parent_id')
            ->visibleTo($user)
            ->tap($isActive)
            ->when($like, fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->whereRaw("name like ? escape '!'", [$like])
                ->orWhereHas('subProjects', fn (Builder $subs) => $subs->whereRaw("name like ? escape '!'", [$like]))))
            ->when($filters['manager'] ?? null, fn (Builder $query, $manager) => $query->whereHas('managers', fn (Builder $managers) => $managers->whereKey($manager)))
            ->with(['managers', 'subProjects' => $isActive])
            ->withCount(['people', 'subProjects'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        $managedIds = $user->managedProjects()->pluck('projects.id')->all();
        $canOpen = fn (Project $project) => $user->hasAdminAccess() || in_array($project->getKey(), $managedIds, true);
        $sees = $user->hasAdminAccess() || $managedIds !== [];

        return Inertia::render('projects/index', [
            'projects' => $projects->map(fn (Project $project) => [
                'id' => $project->getKey(),
                'name' => $project->name,
                'isActive' => $project->is_active,
                'isSystem' => $project->is_system,
                'canOpen' => $canOpen($project),
                'managers' => $project->managers->map(fn (User $manager) => [
                    'id' => $manager->getKey(),
                    'name' => $manager->name,
                    'canOpen' => $user->can('view', $manager),
                ])->all(),
                'people' => $project->people_count,
                'subProjectCount' => $project->sub_projects_count,
                'subProjects' => $project->subProjects->map(fn (Project $sub) => [
                    'id' => $sub->getKey(),
                    'projectId' => $project->getKey(),
                    'name' => $sub->name,
                    'isActive' => $sub->is_active,
                ])->all(),
            ])->all(),
            'filters' => [
                'q' => $search ?? '',
                'status' => $status ?? '',
                'manager' => (string) ($filters['manager'] ?? ''),
            ],
            'managerOptions' => $sees
                ? User::query()->whereHas('managedProjects')->orderBy('name')->get(['id', 'name'])->map(fn (User $manager) => [
                    'id' => $manager->getKey(),
                    'name' => $manager->name,
                ])->all()
                : [],
            'showManagement' => $sees,
            'canCreate' => $user->can('create', Project::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Project::class);

        return Inertia::render('projects/create', [
            'people' => User::query()->orderBy('name')->get(['id', 'name'])->map(fn (User $person) => [
                'id' => $person->getKey(),
                'name' => $person->name,
            ])->all(),
            'activities' => Activity::query()
                ->where('is_active', true)->where('is_system', false)
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn (Activity $activity) => ['id' => $activity->getKey(), 'name' => $activity->name])->all(),
        ]);
    }

    /**
     * Add a project. Legal Holiday is always enabled, so only the others are stored.
     */
    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $project = DB::transaction(function () use ($data) {
            $project = Project::create(['name' => $data['name'], 'is_active' => $data['is_active']]);

            $managers = collect($data['managers'] ?? [])->unique();
            $people = collect($data['people'] ?? [])->unique()->diff($managers);

            $project->people()->attach(
                $managers->mapWithKeys(fn ($id) => [$id => ['is_manager' => true]])
                    ->union($people->mapWithKeys(fn ($id) => [$id => ['is_manager' => false]]))
                    ->all(),
            );
            $project->activities()->attach(collect($data['activities'] ?? [])->unique()->all());

            return $project;
        });

        $this->audit->record(
            $request->user(),
            AuditAction::ProjectAdded,
            $project,
            $project->name,
            null,
            $this->snapshot($project),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project added.')]);

        return to_route('projects.show', $project);
    }

    public function show(Request $request, Project $project): Response
    {
        $user = $request->user();

        Gate::authorize('view', $project);

        $project->load(['managers:id,name,profile_photo_path', 'subProjects']);

        $enabled = $project->activities()->get()->keyBy('id');

        $people = fn (iterable $users) => collect($users)->map(fn (User $person) => [
            'id' => $person->getKey(),
            'name' => $person->name,
            'isManager' => (bool) ($person->pivot->is_manager ?? false),
        ])->values()->all();

        return Inertia::render('projects/show', [
            'project' => [
                'id' => $project->getKey(),
                'name' => $project->name,
                'isActive' => $project->is_active,
                'isSystem' => $project->is_system,
                'canDeletePermanently' => $project->canBeDeletedPermanently(),
            ],
            'can' => [
                'update' => $user->can('update', $project),
                'manageManagers' => $user->can('manageManagers', $project),
                'managePeople' => $user->can('managePeople', $project),
                'manageSubProjects' => $user->can('manageSubProjects', $project),
                'manageActivities' => $user->can('manageActivities', $project),
                'delete' => $user->can('delete', $project),
            ],
            'managers' => $people($project->managers),
            'people' => $project->is_system ? [] : $people($project->people()->orderBy('name')->get()),
            'peopleCount' => $project->people()->count(),
            'managerCandidates' => $this->candidates($project, managers: true),
            'personCandidates' => $this->candidates($project, managers: false),
            'subProjects' => $project->subProjects->map(fn (Project $sub) => [
                'id' => $sub->getKey(),
                'name' => $sub->name,
                'isActive' => $sub->is_active,
                'canDeletePermanently' => $sub->canBeDeletedPermanently(),
            ])->all(),
            'activities' => Activity::query()
                ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', $enabled->keys()))
                ->orderByDesc('is_system')->orderBy('name')->get()
                ->map(fn (Activity $activity) => [
                    'id' => $activity->getKey(),
                    'name' => $activity->name,
                    'isSystem' => $activity->is_system,
                    'isActive' => $activity->is_active,
                    'locked' => $activity->default_billability === Billability::NonBillable,
                    'enabled' => $activity->is_system || $enabled->has($activity->getKey()),
                    'billing' => $this->billingChoice($activity, $enabled->get($activity->getKey())?->pivot->is_billable),
                ])->all(),
        ]);
    }

    /**
     * Name and Active switch.
     */
    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $before = $this->snapshot($project);

        $project->update($request->validated());

        $after = $this->snapshot($project);

        if ($before !== $after) {
            $this->audit->record($request->user(), AuditAction::ProjectChanged, $project, $project->name, $before, $after);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project saved.')]);

        return to_route('projects.show', $project);
    }

    /**
     * Delete (hide) a project and its sub-projects. Their time stays in reports.
     */
    public function destroy(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('delete', $project);

        $before = $this->snapshot($project);

        DB::transaction(function () use ($project) {
            $project->subProjects()->delete();
            $project->delete();
        });

        $this->audit->record($request->user(), AuditAction::ProjectDeleted, $project, $project->name, $before, null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project deleted.')]);

        return to_route('projects.index');
    }

    /**
     * Remove a project for good. Only possible when no time was ever tracked on it or its
     * sub-projects, which is checked again here, when the person confirms.
     */
    public function forceDestroy(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('delete', $project);

        if (! $project->canBeDeletedPermanently()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Time has been tracked on this project, so it can only be deleted (hidden), not removed permanently.'),
            ]);

            return to_route('projects.show', $project);
        }

        $before = $this->snapshot($project);

        DB::transaction(function () use ($project) {
            $project->subProjects()->withTrashed()->forceDelete();
            $project->forceDelete();
        });

        $this->audit->record($request->user(), AuditAction::ProjectDeletedPermanently, $project, $project->name, $before, null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project deleted permanently.')]);

        return to_route('projects.index');
    }

    /**
     * What an audit entry stores about a project: who is on it and what it uses.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Project $project): array
    {
        return [
            'name' => $project->name,
            'is_active' => $project->is_active,
            'managers' => $project->managers()->orderBy('name')->pluck('name')->all(),
            'people' => $project->people()->count(),
            'sub_projects' => $project->subProjects()->pluck('name')->all(),
            'activities' => $project->activities()->orderBy('name')->pluck('name')->all(),
        ];
    }

    /**
     * People who can still be added, as managers or as people.
     *
     * @return list<array{id: int, name: string}>
     */
    private function candidates(Project $project, bool $managers): array
    {
        if ($project->is_system) {
            return [];
        }

        return User::query()
            ->whereDoesntHave('projects', fn (Builder $assigned) => $assigned
                ->whereKey($project->getKey())
                ->when($managers, fn (Builder $query) => $query->where('project_user.is_manager', true)))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $person) => ['id' => $person->getKey(), 'name' => $person->name])->all();
    }

    private function billingChoice(Activity $activity, ?bool $override): string
    {
        if ($activity->default_billability === Billability::NonBillable) {
            return 'non_billable';
        }

        return match ($override) {
            true => 'billable',
            false => 'non_billable',
            default => 'billable',
        };
    }
}
