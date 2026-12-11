<?php

namespace App\Services;

use App\Models\MonthApproval;
use App\Models\Project;
use App\Models\User;
use App\Support\MonthWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The company-wide numbers for the Owner's Dashboard: one calendar month, rolled up by top-level
 * project, with the previous months for the trend. It never ranks people; people only appear
 * as exceptions (time missing, a month still to approve).
 */
class CompanyOverview
{
    public function __construct(private LongDays $longDays) {}

    /**
     * Hours a person is expected to work on a weekday, used for the utilization figure.
     */
    public const HOURS_PER_DAY = 8;

    public const TREND_MONTHS = 6;

    public const TOP_PROJECTS = 10;

    /**
     * How many people the Month approval card lists (those still waiting first).
     */
    public const APPROVAL_LISTED = 8;

    /**
     * How many days back the "time missing" check looks, and how many weekdays without time
     * a person needs before they are listed.
     */
    public const MISSING_LOOKBACK_DAYS = 14;

    public const MISSING_MINIMUM = 3;

    /**
     * @return array<string, mixed>
     */
    public function for(CarbonImmutable $month): array
    {
        $today = now()->startOfDay()->toImmutable();
        $from = $month->startOfMonth();
        $to = $month->endOfMonth()->startOfDay();

        $people = User::query()->expectedToTrackTime()->pluck('name', 'id');

        $trend = $this->trend($month);
        $current = $trend->last();
        $previous = $trend->count() > 1 ? $trend->get($trend->count() - 2) : null;

        $rows = $this->rows($from, $to);
        $total = (int) $rows->sum('minutes');
        $billable = (int) $rows->where('billable', true)->sum('minutes');

        return [
            'cards' => $this->cards($people, $month, $today, $rows, $total, $billable, $current, $previous),
            'projects' => $this->projects($rows, $total),
            'activities' => $this->activities($rows),
            'nonClient' => $this->nonClient($rows, $total),
            'trend' => $trend->values()->all(),
            'approval' => $this->approval($people, $month, $today),
            'attention' => $this->attention($people, $from, $to, $today, $rows),
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ];
    }

    /**
     * Minutes per top-level project, activity and billable flag for the period.
     *
     * @return Collection<int, object{project_id: int, activity_id: int, billable: bool, minutes: int}>
     */
    private function rows(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('time_entries as entry')
            ->join('projects as project', 'project.id', '=', 'entry.project_id')
            ->whereBetween('entry.date', [$from->toDateString(), $to->toDateString()])
            ->groupByRaw('coalesce(project.parent_id, project.id), entry.activity_id, entry.billable')
            ->selectRaw('coalesce(project.parent_id, project.id) as project_id, entry.activity_id, entry.billable, sum(entry.duration_minutes) as minutes')
            ->get()
            ->map(fn ($row) => (object) [
                'project_id' => (int) $row->project_id,
                'activity_id' => (int) $row->activity_id,
                'billable' => (bool) $row->billable,
                'minutes' => (int) $row->minutes,
            ]);
    }

    /**
     * Total and billable minutes for the selected month and the months before it.
     *
     * @return Collection<int, array{month: string, label: string, minutes: int, billableMinutes: int, billablePercent: int|null}>
     */
    private function trend(CarbonImmutable $month): Collection
    {
        $first = $month->startOfMonth()->subMonthsNoOverflow(self::TREND_MONTHS - 1);

        $perMonth = DB::table('time_entries')
            ->whereBetween('date', [$first->toDateString(), $month->endOfMonth()->toDateString()])
            ->groupBy('date', 'billable')
            ->selectRaw('date, billable, sum(duration_minutes) as minutes')
            ->get()
            ->groupBy(fn ($row) => CarbonImmutable::parse($row->date)->format('Y-m'));

        return collect(range(0, self::TREND_MONTHS - 1))->map(function (int $offset) use ($first, $perMonth) {
            $start = $first->addMonthsNoOverflow($offset);
            $entries = $perMonth->get($start->format('Y-m'), collect());
            $minutes = (int) $entries->sum('minutes');
            $billable = (int) $entries->where('billable', 1)->sum('minutes');

            return [
                'month' => $start->format('Y-m'),
                'label' => $start->format('M'),
                'minutes' => $minutes,
                'billableMinutes' => $billable,
                'billablePercent' => $minutes === 0 ? null : (int) round($billable / $minutes * 100),
            ];
        });
    }

    /**
     * @param  Collection<int, string>  $people
     * @param  Collection<int, object>  $rows
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>|null  $previous
     * @return array<string, mixed>
     */
    private function cards(Collection $people, CarbonImmutable $month, CarbonImmutable $today, Collection $rows, int $total, int $billable, array $current, ?array $previous): array
    {
        $end = $month->endOfMonth()->startOfDay()->min($today);
        $weekdays = 0;

        for ($day = $month->startOfMonth(); $day->lte($end); $day = $day->addDay()) {
            if ($day->isWeekday()) {
                $weekdays++;
            }
        }

        $capacity = $people->count() * $weekdays * self::HOURS_PER_DAY * 60;

        $loggedToDate = (int) DB::table('time_entries')
            ->whereBetween('date', [$month->startOfMonth()->toDateString(), $end->toDateString()])
            ->sum('duration_minutes');

        $loggers = DB::table('time_entries')
            ->whereBetween('date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->whereIn('user_id', $people->keys())
            ->distinct()
            ->count('user_id');

        return [
            'totalMinutes' => $total,
            'previousTotalMinutes' => $previous['minutes'] ?? null,
            'billablePercent' => $current['billablePercent'],
            'previousBillablePercent' => $previous['billablePercent'] ?? null,
            'utilizationPercent' => $capacity === 0 ? null : (int) round($loggedToDate / $capacity * 100),
            'peopleLogging' => $loggers,
            'peopleTotal' => $people->count(),
        ];
    }

    /**
     * The projects with the most time, billable and non-billable, with sub-projects rolled up.
     *
     * @param  Collection<int, object>  $rows
     * @return list<array<string, mixed>>
     */
    private function projects(Collection $rows, int $total): array
    {
        $top = $rows->groupBy('project_id')
            ->map(fn (Collection $group, $id) => [
                'id' => (int) $id,
                'minutes' => (int) $group->sum('minutes'),
                'billableMinutes' => (int) $group->where('billable', true)->sum('minutes'),
            ])
            ->sortByDesc('minutes')
            ->take(self::TOP_PROJECTS)
            ->values();

        $names = Project::withTrashed()->whereIn('id', $top->pluck('id'))->get()->keyBy('id');

        return $top->map(fn (array $project) => $project + [
            'name' => $names[$project['id']]->name,
            'isActive' => (bool) $names[$project['id']]->is_active && ! $names[$project['id']]->trashed(),
            'isSystem' => (bool) $names[$project['id']]->is_system,
            'share' => $total === 0 ? 0 : (int) round($project['minutes'] / $total * 100),
        ])->all();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array<string, mixed>>
     */
    private function activities(Collection $rows): array
    {
        $grouped = $rows->groupBy('activity_id')->map(fn (Collection $group, $id) => [
            'id' => (int) $id,
            'minutes' => (int) $group->sum('minutes'),
            'billableMinutes' => (int) $group->where('billable', true)->sum('minutes'),
        ])->sortByDesc('minutes')->values();

        $names = DB::table('activities')->whereIn('id', $grouped->pluck('id'))->pluck('name', 'id');

        return $grouped->map(fn (array $activity) => $activity + ['name' => $names[$activity['id']] ?? '–'])->all();
    }

    /**
     * Time on the Internal project (Legal Holiday, Vacation, Bench and so on), as a share of all time.
     *
     * @param  Collection<int, object>  $rows
     * @return array<string, mixed>
     */
    private function nonClient(Collection $rows, int $total): array
    {
        $internal = Project::query()->where('is_system', true)->value('id');
        $mine = $rows->where('project_id', $internal);

        $names = DB::table('activities')->whereIn('id', $mine->pluck('activity_id'))->pluck('name', 'id');

        $minutes = (int) $mine->sum('minutes');

        return [
            'minutes' => $minutes,
            'share' => $total === 0 ? null : (int) round($minutes / $total * 100),
            'activities' => $mine->groupBy('activity_id')
                ->map(fn (Collection $group, $id) => ['name' => $names[$id] ?? '–', 'minutes' => (int) $group->sum('minutes')])
                ->sortByDesc('minutes')
                ->values()
                ->all(),
        ];
    }

    /**
     * How many people's month is approved. A month that has not ended cannot be approved, so
     * for the current month this is the previous month.
     *
     * @param  Collection<int, string>  $people
     * @return array<string, mixed>
     */
    public function approval(Collection $people, CarbonImmutable $month, CarbonImmutable $today): array
    {
        $target = $month->startOfMonth()->lt($today->startOfMonth()) ? $month->startOfMonth() : $today->startOfMonth()->subMonthNoOverflow();

        $approved = MonthApproval::query()
            ->whereDate('month', $target)
            ->where('approved', true)
            ->whereIn('user_id', $people->keys())
            ->pluck('user_id');

        $waiting = $people->except($approved->all());

        $listed = $people
            ->map(fn (string $name, int $id) => ['id' => $id, 'name' => $name, 'approved' => $approved->contains($id)])
            ->sortBy([['approved', 'asc'], ['name', 'asc']])
            ->values()
            ->take(self::APPROVAL_LISTED)
            ->all();

        return [
            'month' => $target->format('Y-m'),
            'label' => $target->format('F Y'),
            'approved' => $approved->count(),
            'total' => $people->count(),
            'waiting' => $waiting->count(),
            'people' => $listed,
            'waitingPeople' => $waiting->map(fn (string $name, int $id) => ['id' => $id, 'name' => $name])->sortBy('name')->values()->take(10)->all(),
        ];
    }

    /**
     * Exceptions worth a look: people with several weekdays without time, days above the daily
     * limit, and inactive projects that still received time.
     *
     * @param  Collection<int, string>  $people
     * @param  Collection<int, object>  $rows
     * @return array<string, mixed>
     */
    private function attention(Collection $people, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $today, Collection $rows): array
    {
        $inactive = collect($this->projects($rows, 0))
            ->filter(fn (array $project) => ! $project['isActive'] && ! $project['isSystem'])
            ->map(fn (array $project) => ['id' => $project['id'], 'name' => $project['name'], 'minutes' => $project['minutes']])
            ->values()
            ->all();

        return [
            'missingTime' => $this->missingTime($people, $today),
            'daysOverLimit' => $this->longDays->openCount($people, $from),
            'overLimitHours' => TimeEntryService::OVERTIME_MINUTES / 60,
            'inactiveProjects' => $inactive,
        ];
    }

    /**
     * People with several weekdays without time in the last two weeks, inside months that can
     * still be changed. This is about now, whichever month the overview shows.
     *
     * @param  Collection<int, string>  $people
     * @return list<array{id: int, name: string, days: int, firstDate: string}>
     */
    public function missingTime(Collection $people, CarbonImmutable $today): array
    {
        $result = [];

        foreach ($this->missingDays($people, $today) as $id => $dates) {
            $result[] = ['id' => $id, 'name' => $people[$id], 'days' => count($dates), 'firstDate' => $dates[0]];
        }

        usort($result, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $result;
    }

    /**
     * The weekdays without time in the last two weeks for each person who has at least
     * MISSING_MINIMUM of them, as dates (Y-m-d), oldest first. Weekdays in an approved month are
     * not counted.
     *
     * @param  Collection<int, string>  $people
     * @return array<int, list<string>>
     */
    public function missingDays(Collection $people, CarbonImmutable $today): array
    {
        $start = $today->subDays(self::MISSING_LOOKBACK_DAYS)->max(MonthWindow::earliest()->toImmutable());
        $end = $today->subDay();

        if ($start->gt($end)) {
            return [];
        }

        $logged = DB::table('time_entries')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('user_id', $people->keys())
            ->select('user_id', 'date')
            ->distinct()
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $entries) => $entries->map(fn ($entry) => CarbonImmutable::parse($entry->date)->toDateString())->all());

        $approvedMonths = MonthApproval::query()
            ->where('approved', true)
            ->whereIn('user_id', $people->keys())
            ->whereDate('month', '>=', $start->startOfMonth()->toDateString())
            ->get(['user_id', 'month'])
            ->map(fn (MonthApproval $approval) => $approval->user_id.'|'.CarbonImmutable::parse($approval->month)->format('Y-m'))
            ->all();

        $result = [];

        foreach ($people as $id => $name) {
            $loggedDays = $logged->get($id, []);
            $missing = [];

            for ($day = $start; $day->lte($end); $day = $day->addDay()) {
                if ($day->isWeekday()
                    && ! in_array($day->toDateString(), $loggedDays, true)
                    && ! in_array($id.'|'.$day->format('Y-m'), $approvedMonths, true)) {
                    $missing[] = $day->toDateString();
                }
            }

            if (count($missing) >= self::MISSING_MINIMUM) {
                $result[(int) $id] = $missing;
            }
        }

        return $result;
    }
}
