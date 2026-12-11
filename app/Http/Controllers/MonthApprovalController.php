<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MonthApproval;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\MonthApprovals;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Month approval: pick a past month, review everything a person logged in it, then approve.
 */
class MonthApprovalController extends Controller
{
    public function __construct(private MonthApprovals $approvals) {}

    /**
     * The people the signed-in person may approve, for a past month.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $actor = $request->user();

        $month = $this->approvals->endedMonth($request->query('month'))
            ?? now()->startOfMonth()->subMonthNoOverflow()->toImmutable();

        $people = User::query()
            ->approvableBy($actor)
            ->with(['projects' => fn ($projects) => $projects->whereNull('parent_id')->where('is_system', false)->orderBy('name')])
            ->orderBy('name')
            ->get();

        $totals = TimeEntry::query()
            ->whereIn('user_id', $people->modelKeys())
            ->whereBetween('date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->selectRaw('user_id, sum(duration_minutes) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $approvals = MonthApproval::query()
            ->whereIn('user_id', $people->modelKeys())
            ->whereDate('month', $month)
            ->where('approved', true)
            ->with('approver')
            ->get()
            ->keyBy('user_id');

        return Inertia::render('month-approval/index', [
            'month' => $month->format('Y-m'),
            'months' => $this->monthOptions(),
            'people' => $people->map(function (User $person) use ($totals, $approvals) {
                $approval = $approvals->get($person->getKey());

                return [
                    'id' => $person->getKey(),
                    'name' => $person->name,
                    'photoUrl' => $person->profile_photo_url,
                    'projects' => $person->projects->pluck('name')->all(),
                    'minutes' => (int) ($totals[$person->getKey()] ?? 0),
                    'approved' => $approval !== null,
                    'approvedBy' => $approval?->approver?->name,
                    'approvedAt' => $approval?->approved_at?->format('j M Y, H:i'),
                    'selfApproved' => $approval !== null && $approval->approved_by === $person->getKey(),
                ];
            })->all(),
        ]);
    }

    /**
     * Everything the person logged in the month, for the approver to check.
     */
    public function show(Request $request, User $person, string $month): Response
    {
        $start = $this->approvals->endedMonth($month) ?? abort(404);

        Gate::authorize('reviewMonth', $person);

        $actor = $request->user();
        $end = $start->endOfMonth()->startOfDay();
        $threshold = Setting::highDailyHoursThreshold() * 60;

        $entries = TimeEntry::query()
            ->where('user_id', $person->getKey())
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->with(['project.parent', 'activity'])
            ->orderBy('date')->orderBy('id')
            ->get();

        $changes = AuditLog::query()
            ->where('subject_type', (new TimeEntry)->getMorphClass())
            ->whereIn('subject_id', $entries->modelKeys())
            ->whereIn('action', ['time_entry.created', 'time_entry.updated'])
            ->where('created_at', '>', $end->endOfDay())
            ->with('actor')
            ->orderBy('id')
            ->get()
            ->groupBy('subject_id')
            ->map(fn ($logs) => $logs->last());

        $byDate = $entries->groupBy(fn (TimeEntry $entry) => $entry->date->toDateString());
        $days = [];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $rows = $byDate->get($day->toDateString(), collect());

            if ($rows->isEmpty() && ! $day->isWeekday()) {
                continue;
            }

            $subtotal = (int) $rows->sum('duration_minutes');

            $days[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('D j M'),
                'isGap' => $rows->isEmpty(),
                'subtotal' => $subtotal,
                'aboveLimit' => $subtotal > $threshold,
                'entries' => $rows->map(fn (TimeEntry $entry) => [
                    'id' => $entry->getKey(),
                    'projectLabel' => $entry->projectLabel(),
                    'activity' => $entry->activity->name,
                    'minutes' => $entry->duration_minutes,
                    'billable' => $entry->billable,
                    'notes' => $entry->notes,
                    'changed' => ($log = $changes->get($entry->getKey())) === null ? null : [
                        'by' => $log->actor?->name ?? '–',
                        'at' => $log->created_at->format('j M Y, H:i'),
                        'added' => $log->action === 'time_entry.created',
                    ],
                ])->values()->all(),
            ];
        }

        $approval = $this->approvals->approval($person, $start);

        return Inertia::render('month-approval/show', [
            'person' => ['id' => $person->getKey(), 'name' => $person->name],
            'month' => $start->format('Y-m'),
            'monthLabel' => $start->format('F Y'),
            'days' => $days,
            'total' => (int) $entries->sum('duration_minutes'),
            'byProject' => $entries
                ->groupBy(fn (TimeEntry $entry) => $entry->project->parent?->name ?? $entry->project->name)
                ->map(fn ($rows, $name) => ['name' => $name, 'minutes' => (int) $rows->sum('duration_minutes')])
                ->sortBy('name')->values()->all(),
            'highDailyHours' => Setting::highDailyHoursThreshold(),
            'version' => $this->approvals->version($person, $start),
            'approval' => $approval === null ? null : [
                'by' => $approval->approver?->name,
                'at' => $approval->approved_at?->format('j M Y, H:i'),
                'self' => $approval->approved_by === $person->getKey(),
            ],
            'isSelf' => $actor->is($person),
            'canApprove' => $approval === null,
            'canUnapprove' => $approval !== null && $actor->can('unapproveMonth', $person),
        ]);
    }

    public function approve(Request $request, User $person, string $month): RedirectResponse
    {
        $start = $this->approvals->endedMonth($month) ?? abort(404);

        Gate::authorize('reviewMonth', $person);

        $data = $request->validate(['version' => ['required', 'string']]);

        try {
            $this->approvals->approve($request->user(), $person, $start, $data['version']);
        } catch (ValidationException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->errors()['version'][0]]);

            return to_route('month-approval.show', [$person, $start->format('Y-m')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':month approved for :person.', ['month' => $start->format('F Y'), 'person' => $person->name])]);

        return to_route('month-approval.index', ['month' => $start->format('Y-m')]);
    }

    public function unapprove(Request $request, User $person, string $month): RedirectResponse
    {
        $start = $this->approvals->endedMonth($month) ?? abort(404);

        Gate::authorize('unapproveMonth', $person);

        $this->approvals->unapprove($request->user(), $person, $start);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':month re-opened for :person.', ['month' => $start->format('F Y'), 'person' => $person->name])]);

        return to_route('month-approval.show', [$person, $start->format('Y-m')]);
    }

    /**
     * The past months that can be picked: from the first month with time (or the previous
     * month) up to the previous month, newest first.
     *
     * @return list<array{value: string, label: string}>
     */
    private function monthOptions(): array
    {
        $previous = now()->startOfMonth()->subMonthNoOverflow()->toImmutable();
        $firstEntry = TimeEntry::query()->min('date');
        $first = $firstEntry === null ? $previous : CarbonImmutable::parse($firstEntry)->startOfMonth();
        $first = $first->min($previous)->max($previous->subMonthsNoOverflow(35));

        $options = [];

        for ($month = $previous; $month->gte($first); $month = $month->subMonthNoOverflow()) {
            $options[] = ['value' => $month->format('Y-m'), 'label' => $month->format('F Y')];
        }

        return $options;
    }
}
