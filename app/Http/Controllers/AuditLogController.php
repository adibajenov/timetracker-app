<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditLogPresenter;
use App\Support\PerPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function __construct(private AuditLogPresenter $presenter) {}

    /**
     * The history of what happened, newest first.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AuditLog::class);

        $filters = $this->filters($request);
        $perPage = PerPage::fromRequest($request);

        $logs = AuditLog::query()
            ->with('actor')
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', CarbonImmutable::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<=', CarbonImmutable::parse($to)->endOfDay()))
            ->when($filters['who'] ?? null, fn ($query, $who) => $query->where(
                fn ($inner) => $inner->where('actor_id', $who)->orWhere('person_id', $who),
            ))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->whereRaw(
                "subject_summary like ? escape '!'",
                ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%'],
            ))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('audit-log/index', [
            'entries' => $logs->getCollection()->map(fn (AuditLog $log) => [
                'id' => $log->getKey(),
                'when' => $log->created_at->format('j M Y, H:i'),
                'who' => $log->actor?->name ?? '–',
                'action' => $log->actionLabel(),
                'subject' => $log->subject_summary ?? '–',
            ])->all(),
            'pagination' => [
                'from' => $logs->firstItem() ?? 0,
                'to' => $logs->lastItem() ?? 0,
                'total' => $logs->total(),
                'perPage' => $perPage,
                'perPageOptions' => PerPage::OPTIONS,
                'previousUrl' => $logs->previousPageUrl(),
                'nextUrl' => $logs->nextPageUrl(),
            ],
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'who' => (string) ($filters['who'] ?? ''),
                'action' => $filters['action'] ?? '',
                'q' => $filters['q'] ?? '',
            ],
            'people' => User::withTrashed()->orderBy('name')->get(['id', 'name'])->map(fn (User $user) => [
                'id' => $user->getKey(),
                'name' => $user->name,
            ])->all(),
            'actions' => array_map(fn (AuditAction $action) => [
                'value' => $action->value,
                'label' => $action->label(),
            ], AuditAction::cases()),
        ]);
    }

    /**
     * One entry, with the values before and after side by side.
     */
    public function show(AuditLog $auditLog): Response
    {
        Gate::authorize('view', $auditLog);

        $auditLog->load('actor');

        return Inertia::render('audit-log/show', [
            'entry' => [
                'action' => $auditLog->actionLabel(),
                'when' => $auditLog->created_at->format('j M Y, H:i'),
                'who' => $auditLog->actor
                    ? sprintf('%s (%s)', $auditLog->actor->name, ucfirst($auditLog->actor->role->value))
                    : '–',
                'subject' => $auditLog->subject_summary ?? '–',
                'hasBefore' => $auditLog->before !== null,
                'hasAfter' => $auditLog->after !== null,
                'rows' => $this->presenter->rows($auditLog),
            ],
        ]);
    }

    /**
     * The filters that are valid; anything else is ignored.
     *
     * @return array<string, string>
     */
    private function filters(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'who' => ['nullable', 'integer'],
            'action' => ['nullable', Rule::enum(AuditAction::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return array_filter($validator->valid(), fn ($value) => $value !== null && $value !== '');
    }
}
