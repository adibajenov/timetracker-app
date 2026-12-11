<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\SaveTimeEntryRequest;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\OvertimeAlerts;
use App\Services\PersonalOverview;
use App\Services\TimeEntryService;
use App\Support\TimesheetPanel;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Timesheet: one page with the entry form, the log of the selected day and a month calendar.
 */
class TimesheetController extends Controller
{
    public function __construct(private TimeEntryService $entries, private OvertimeAlerts $overtime) {}

    public function index(Request $request, TimesheetPanel $panel, PersonalOverview $overview): Response
    {
        $actor = $request->user();

        $query = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'user' => ['nullable', 'integer'],
        ]);

        $person = isset($query['user']) ? User::findOrFail($query['user']) : $actor;

        Gate::authorize('viewTimesheet', $person);

        $date = CarbonImmutable::parse($query['date'] ?? now()->toDateString())->startOfDay();

        return Inertia::render('timesheet/index', [
            'person' => ['id' => $person->getKey(), 'name' => $person->name, 'isSelf' => $actor->is($person)],
            'people' => $actor->hasAdminAccess()
                ? User::query()->where('role', '!=', UserRole::Owner->value)->orderBy('name')->get(['id', 'name'])->map(fn (User $user) => ['id' => $user->getKey(), 'name' => $user->name])->all()
                : [],
            'calendar' => $this->calendar($person, $date),
            'shortcuts' => $overview->shortcuts($person, now()->startOfDay()->toImmutable()),
            'repeat' => $overview->repeat($person, now()->startOfDay()->toImmutable(), $date),
        ] + $panel->props($person, $date));
    }

    public function store(SaveTimeEntryRequest $request): RedirectResponse
    {
        $person = $request->person();

        $entry = $this->entries->save($request->user(), $person, $request->validated(), null, $request->user()->is($person), $request->boolean('overtime_confirmed'));

        return $this->saved($request, $person, $entry);
    }

    public function update(SaveTimeEntryRequest $request, TimeEntry $entry): RedirectResponse
    {
        $person = $request->person();

        $entry = $this->entries->save($request->user(), $person, $request->validated(), $entry, $request->user()->is($person), $request->boolean('overtime_confirmed'));

        return $this->saved($request, $person, $entry);
    }

    /**
     * Copy the person's entries (the signed-in person's, or another person's when an Admin passes user_id) from an earlier day to the given day. Every entry goes through
     * the normal save rules, so locked or approved months, the 24 hour cap and the audit log all
     * apply; entries that break a rule are skipped and the first reason is shown.
     */
    public function repeat(Request $request): RedirectResponse
    {
        $actor = $request->user();

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'source' => ['required', 'date_format:Y-m-d', 'before:date'],
            'user_id' => ['nullable', 'integer'],
            'overtime_confirmed' => ['nullable', 'boolean'],
        ]);

        $person = isset($data['user_id']) ? User::findOrFail($data['user_id']) : $actor;

        Gate::authorize('manageTime', $person);

        $copied = 0;
        $skipped = 0;
        $reason = null;
        $created = collect();
        $day = CarbonImmutable::parse($data['date'])->startOfDay();
        $askOvertime = $actor->is($person);

        $entries = TimeEntry::query()
            ->where('user_id', $person->getKey())
            ->whereDate('date', $data['source'])
            ->with('project')
            ->orderBy('id')
            ->get();

        if ($askOvertime && ! $request->boolean('overtime_confirmed')
            && $this->entries->dayTotal($person, $day) + (int) $entries->sum('duration_minutes') > TimeEntryService::OVERTIME_MINUTES) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('Nothing was copied: the day would be above :hours hours. Confirm the overtime to copy.', ['hours' => TimeEntryService::OVERTIME_MINUTES / 60])]);

            return $this->back($request, $person, $data['date']);
        }

        foreach ($entries as $entry) {
            try {
                $created->push($this->entries->save($actor, $person, [
                    'date' => $data['date'],
                    'project_id' => $entry->project->parent_id ?? $entry->project_id,
                    'sub_project_id' => $entry->project->parent_id !== null ? $entry->project_id : null,
                    'activity_id' => $entry->activity_id,
                    'hours' => intdiv($entry->duration_minutes, 60),
                    'minutes' => $entry->duration_minutes % 60,
                    'notes' => $entry->notes,
                ]));
                $copied++;
            } catch (ValidationException $exception) {
                $skipped++;
                $reason ??= collect($exception->errors())->flatten()->first();
            }
        }

        $dayTotal = $this->entries->dayTotal($person, $day);

        if ($askOvertime && $copied > 0 && $dayTotal > TimeEntryService::OVERTIME_MINUTES) {
            $this->overtime->notify($person, $day, $dayTotal, $created);
        }

        $label = CarbonImmutable::parse($data['source'])->format('D j M');

        Inertia::flash('toast', $skipped === 0 && $copied > 0
            ? ['type' => 'success', 'message' => trans_choice('Copied :count entry from :day.|Copied :count entries from :day.', $copied, ['day' => $label])]
            : ['type' => 'warning', 'message' => __(':copied copied, :skipped skipped (:reason)', ['copied' => $copied, 'skipped' => $skipped, 'reason' => $reason ?? __('nothing to copy')])]);

        return $this->back($request, $person, $data['date']);
    }

    public function destroy(Request $request, TimeEntry $entry): RedirectResponse
    {
        Gate::authorize('delete', $entry);

        $person = $entry->user;
        $date = $entry->date->toDateString();

        try {
            $this->entries->delete($request->user(), $entry);
        } catch (ValidationException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->errors()['entry'][0]]);

            return $this->back($request, $person, $date);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Entry deleted.')]);

        return $this->back($request, $person, $date);
    }

    private function saved(Request $request, User $person, TimeEntry $entry): RedirectResponse
    {
        $total = $this->entries->dayTotal($person, $entry->date);
        $threshold = Setting::highDailyHoursThreshold();

        Inertia::flash('toast', $total > $threshold * 60
            ? ['type' => 'warning', 'message' => __('Saved. This day now adds up to :total, above the :hours h limit.', ['total' => sprintf('%dh %02dm', intdiv($total, 60), $total % 60), 'hours' => $threshold])]
            : ['type' => 'success', 'message' => __('Entry saved.')]);

        return $this->back($request, $person, $entry->date->toDateString());
    }

    private function back(Request $request, User $person, string $date): RedirectResponse
    {
        if ($request->input('from') === 'dashboard' && $request->user()->is($person)) {
            return to_route('dashboard', ['date' => $date]);
        }

        return to_route('timesheet.index', array_filter([
            'date' => $date,
            'user' => $request->user()->is($person) ? null : $person->getKey(),
        ]));
    }

    /**
     * The month of the selected day as Monday-first weeks, with the total per day.
     *
     * @return array<string, mixed>
     */
    private function calendar(User $person, CarbonInterface $date): array
    {
        $first = $date->startOfMonth();
        $last = $date->endOfMonth()->startOfDay();

        $totals = TimeEntry::query()
            ->where('user_id', $person->getKey())
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->selectRaw('date, sum(duration_minutes) as total')
            ->groupBy('date')
            ->pluck('total', 'date')
            ->mapWithKeys(fn ($total, $day) => [CarbonImmutable::parse($day)->toDateString() => (int) $total]);

        $today = now()->startOfDay();
        $days = [];

        $day = $first->startOfWeek(CarbonInterface::MONDAY);
        $end = $last->endOfWeek(CarbonInterface::SUNDAY);

        while ($day->lte($end)) {
            $inMonth = $day->isSameMonth($first);
            $total = $inMonth ? $totals->get($day->toDateString(), 0) : 0;

            $days[] = [
                'date' => $day->toDateString(),
                'day' => $day->day,
                'inMonth' => $inMonth,
                'total' => $total,
                'isToday' => $day->isSameDay($today),
                'isGap' => $inMonth && $day->isWeekday() && $day->lt($today) && $total === 0,
            ];

            $day = $day->addDay();
        }

        $moveTo = fn (CarbonInterface $month) => $month->isSameMonth($today) ? $today->toDateString() : $month->toDateString();

        return [
            'label' => $first->format('F Y'),
            'weeks' => array_chunk($days, 7),
            'monthTotal' => (int) $totals->sum(),
            'previous' => $moveTo($first->subMonthNoOverflow()->startOfMonth()),
            'next' => $moveTo($first->addMonthNoOverflow()->startOfMonth()),
        ];
    }

    /**
     * The projects the person can record time on, each with its sub-projects and activities.
     *
     * @return list<array<string, mixed>>
     */
    private function projectOptions(User $person): array
    {
        return $person->projects()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderByDesc('is_system')->orderBy('name')
            ->with(['subProjects' => fn ($subs) => $subs->where('is_active', true)])
            ->get()
            ->map(fn (Project $project) => [
                'id' => $project->getKey(),
                'name' => $project->name,
                'subProjects' => $project->subProjects->map(fn (Project $sub) => ['id' => $sub->getKey(), 'name' => $sub->name])->all(),
                'activities' => $project->enabledActivities()->orderByDesc('is_system')->orderBy('name')->get()->map(fn (Activity $activity) => [
                    'id' => $activity->getKey(),
                    'name' => $activity->name,
                    'isSystem' => $activity->is_system,
                    'billable' => $this->billable($project, $activity),
                ])->all(),
            ])->all();
    }

    private function billable(Project $project, Activity $activity): bool
    {
        if ($activity->is_system || $activity->default_billability->value === 'non_billable') {
            return false;
        }

        $override = $project->activities()->whereKey($activity->getKey())->first()?->pivot->is_billable;

        return $override === null ? true : (bool) $override;
    }
}
