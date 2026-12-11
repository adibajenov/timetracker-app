<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Http\Requests\StorePersonRequest;
use App\Http\Requests\UpdatePersonRequest;
use App\Models\MonthApproval;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PersonInvitations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PersonController extends Controller
{
    public function __construct(private AuditLogger $audit, private PersonInvitations $invitations) {}

    /**
     * All the people the signed-in person may see, in one list, or grouped by project (a person
     * on several projects then appears under each of them). Projects and roles can each be
     * filtered by several values at once.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $user = $request->user();

        $request->merge([
            'project' => Arr::wrap($request->query('project')),
            'role' => Arr::wrap($request->query('role')),
        ]);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'project' => ['array'],
            'project.*' => ['integer'],
            'role' => ['array'],
            'role.*' => [Rule::in(['owner', 'admin', 'user', 'manager'])],
            'grouped' => ['nullable', 'boolean'],
        ]);

        $like = isset($filters['q']) ? '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']).'%' : null;
        $projectIds = array_map('intval', $filters['project'] ?? []);
        $roles = array_values(array_unique($filters['role'] ?? []));
        $grouped = (bool) ($filters['grouped'] ?? false);

        $matchesRole = function (Builder $query) use ($roles) {
            $query->where(function (Builder $inner) use ($roles) {
                $stored = array_values(array_diff($roles, ['manager']));

                if ($stored !== []) {
                    $inner->whereIn('users.role', $stored);
                }

                if (in_array('manager', $roles, true)) {
                    $inner->orWhereHas('managedProjects');
                }
            });
        };

        $matchesSearch = fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
            ->whereRaw("users.name like ? escape '!'", [$like])
            ->orWhereRaw("users.email like ? escape '!'", [$like]));

        $props = [
            'filters' => [
                'q' => $filters['q'] ?? '',
                'project' => array_map('strval', $projectIds),
                'role' => $roles,
                'grouped' => $grouped,
            ],
            'projectOptions' => Project::query()
                ->whereNull('parent_id')
                ->when(! $user->hasAdminAccess(), fn (Builder $query) => $query->whereHas('managers', fn (Builder $managers) => $managers->whereKey($user->getKey())))
                ->orderByDesc('is_system')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Project $project) => ['id' => $project->getKey(), 'name' => $project->name])->all(),
            'canCreate' => $user->can('create', User::class),
        ];

        if (! $grouped) {
            $people = User::query()
                ->when(! $user->hasAdminAccess(), fn (Builder $query) => $query->whereHas('projects', fn (Builder $projects) => $projects->whereIn('projects.id', $user->managedProjects()->select('projects.id'))))
                ->when($like, $matchesSearch)
                ->when($projectIds !== [], fn (Builder $query) => $query->whereHas('projects', fn (Builder $projects) => $projects->whereIn('projects.id', $projectIds)))
                ->when($roles !== [], $matchesRole)
                ->orderBy('name')
                ->get();

            return Inertia::render('people/index', $props + [
                'people' => $people->map(fn (User $person) => [
                    'id' => $person->getKey(),
                    'name' => $person->name,
                    'email' => $person->email,
                    'photoUrl' => $person->profile_photo_url,
                    'role' => $person->role->value,
                    'canOpen' => $user->can('view', $person),
                ])->all(),
            ]);
        }

        $projects = Project::query()
            ->whereNull('parent_id')
            ->when(! $user->hasAdminAccess(), fn (Builder $query) => $query->whereHas('managers', fn (Builder $managers) => $managers->whereKey($user->getKey())))
            ->when($projectIds !== [], fn (Builder $query) => $query->whereKey($projectIds))
            ->with(['people' => fn ($people) => $people
                ->when($like, $matchesSearch)
                ->when($roles !== [], $matchesRole)
                ->orderBy('users.name')])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->filter(fn (Project $project) => $project->people->isNotEmpty() || ! ($like || $roles !== []));

        return Inertia::render('people/index', $props + [
            'groups' => $projects->map(fn (Project $project) => [
                'id' => $project->getKey(),
                'name' => $project->name,
                'isSystem' => $project->is_system,
                'people' => $project->people->map(fn (User $person) => [
                    'id' => $person->getKey(),
                    'name' => $person->name,
                    'email' => $person->email,
                    'photoUrl' => $person->profile_photo_url,
                    'role' => $person->role->value,
                    'isManager' => (bool) $person->pivot->is_manager,
                    'canOpen' => $user->can('view', $person),
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('people/create', [
            'projects' => $this->projectOptions(),
        ]);
    }

    /**
     * Add a person and email them an invitation to set their password.
     */
    public function store(StorePersonRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $person = DB::transaction(function () use ($data) {
            $person = new User(['name' => $data['name'], 'email' => $data['email']]);
            $person->forceFill([
                'role' => UserRole::from($data['role']),
                'password' => Str::random(64),
            ])->save();

            $person->projects()->attach(collect($data['assignments'] ?? [])->mapWithKeys(fn (array $assignment) => [
                $assignment['project_id'] => ['is_manager' => (bool) ($assignment['is_manager'] ?? false)],
            ])->all());

            return $person;
        });

        $this->invitations->send($person);

        $this->audit->record(
            $request->user(),
            AuditAction::PersonAdded,
            $person,
            $person->name,
            null,
            $this->snapshot($person),
            $person,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Person added. An invitation has been emailed.')]);

        return to_route('people.show', $person);
    }

    public function show(Request $request, User $person): Response
    {
        $user = $request->user();

        Gate::authorize('view', $person);

        $assignments = $person->projects()->orderByDesc('is_system')->orderBy('name')->get();
        $assignedIds = $assignments->pluck('id');

        return Inertia::render('people/show', [
            'person' => [
                'id' => $person->getKey(),
                'name' => $person->name,
                'email' => $person->email,
                'photoUrl' => $person->profile_photo_url,
                'role' => $person->role->value,
                'canDeletePermanently' => $person->canBeDeletedPermanently(),
            ],
            'can' => [
                'update' => $user->can('update', $person),
                'sendInvitation' => $user->can('sendInvitation', $person),
                'delete' => $user->can('delete', $person),
                'setManagerFlag' => $user->hasAdminAccess(),
            ],
            'assignments' => $assignments->map(fn (Project $project) => [
                'id' => $project->getKey(),
                'name' => $project->name,
                'isSystem' => $project->is_system,
                'isManager' => (bool) $project->pivot->is_manager,
                'canRemove' => $user->can('managePeople', $project),
            ])->all(),
            'months' => $this->monthStatuses($user, $person),
            'projectsToAdd' => collect($this->projectOptions($user))
                ->reject(fn (array $project) => $assignedIds->contains($project['id']))
                ->values()->all(),
        ]);
    }

    public function update(UpdatePersonRequest $request, User $person): RedirectResponse
    {
        $before = $this->snapshot($person);

        $data = $request->validated();

        if ($person->role === UserRole::Owner) {
            $data['role'] = UserRole::Owner->value;
        }

        $person->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => UserRole::from($data['role']),
        ])->save();

        $after = $this->snapshot($person);

        if ($before !== $after) {
            $this->audit->record($request->user(), AuditAction::PersonChanged, $person, $person->name, $before, $after, $person);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Person saved.')]);

        return to_route('people.show', $person);
    }

    /**
     * Email a fresh password setup link, valid for 7 days.
     */
    public function sendInvitation(Request $request, User $person): RedirectResponse
    {
        Gate::authorize('sendInvitation', $person);

        $this->invitations->send($person);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('A password setup link has been emailed.')]);

        return to_route('people.show', $person);
    }

    /**
     * Delete (hide) a person: they can no longer sign in, and their time stays in history.
     */
    public function destroy(Request $request, User $person): RedirectResponse
    {
        Gate::authorize('delete', $person);

        $before = $this->snapshot($person);

        $person->delete();

        $this->audit->record($request->user(), AuditAction::PersonDeleted, $person, $person->name, $before, null, $person);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Person deleted.')]);

        return to_route('people.index');
    }

    /**
     * Remove a person for good. Only possible when no time was ever logged for them, which
     * is checked again here, when the Owner confirms.
     */
    public function forceDestroy(Request $request, User $person): RedirectResponse
    {
        Gate::authorize('delete', $person);

        if (! $person->canBeDeletedPermanently()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Time has been logged for this person, so they can only be deleted (hidden), not removed permanently.'),
            ]);

            return to_route('people.show', $person);
        }

        $before = $this->snapshot($person);

        $person->forceDelete();

        $this->audit->record($request->user(), AuditAction::PersonDeletedPermanently, null, $person->name, $before, null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Person deleted permanently.')]);

        return to_route('people.index');
    }

    /**
     * What an audit entry stores about a person.
     *
     * @return array{name: string, email: string, role: string, projects: list<string>}
     */
    private function snapshot(User $person): array
    {
        return [
            'name' => $person->name,
            'email' => $person->email,
            'role' => $person->role->value,
            'projects' => $person->projects()->where('is_system', false)->orderBy('name')->pluck('name')->all(),
        ];
    }

    /**
     * The projects the signed-in person may assign people to (not Internal, which is automatic).
     *
     * @return list<array{id: int, name: string}>
     */
    private function projectOptions(?User $user = null): array
    {
        return Project::query()
            ->whereNull('parent_id')
            ->where('is_system', false)
            ->when($user !== null && ! $user->hasAdminAccess(), fn (Builder $query) => $query->whereHas('managers', fn (Builder $managers) => $managers->whereKey($user->getKey())))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (Project $project) => ['id' => $project->getKey(), 'name' => $project->name])->all();
    }

    /**
     * The current month (which cannot be approved yet) and the previous month, with their status.
     *
     * @return list<array{label: string, month: string, status: string, canReview: bool}>
     */
    private function monthStatuses(User $user, User $person): array
    {
        $current = now()->startOfMonth();
        $previous = $current->subMonthNoOverflow();

        if (! $person->isExpectedToTrackTime()) {
            return [
                ['label' => $current->format('F Y'), 'month' => $current->format('Y-m'), 'status' => 'not_required', 'canReview' => false],
                ['label' => $previous->format('F Y'), 'month' => $previous->format('Y-m'), 'status' => 'not_required', 'canReview' => false],
            ];
        }

        return [
            ['label' => $current->format('F Y'), 'month' => $current->format('Y-m'), 'status' => 'in_progress', 'canReview' => false],
            [
                'label' => $previous->format('F Y'),
                'month' => $previous->format('Y-m'),
                'status' => MonthApproval::isApproved($person, $previous) ? 'approved' : 'open',
                'canReview' => $user->can('reviewMonth', $person),
            ],
        ];
    }
}
