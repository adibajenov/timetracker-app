<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers for a Manager's "My projects" tab: only time booked on the projects they manage
 * (sub-projects rolled up under their project), and only the people assigned to those projects.
 * It never ranks people; people only appear as exceptions.
 */
class ManagerOverview
{
    public const TREND_MONTHS = 6;

    public const TOP_ACTIVITIES = 8;

    public const QUIET_DAYS = 30;

    public function __construct(private CompanyOverview $company, private LongDays $longDays) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $manager, CarbonImmutable $month): array
    {
        $today = now()->startOfDay()->toImmutable();
        $from = $month->startOfMonth();
        $to = $month->endOfMonth()->startOfDay();

        $managed = $manager->managedProjects()->whereNull('parent_id')->get();
        $ids = $managed->modelKeys();

        $people = User::query()
            ->expectedToTrackTime()
            ->whereHas('projects', fn ($projects) => $projects->whereIn('projects.id', $ids))
            ->pluck('name', 'id');

        $rows = $this->rows($ids, $from, $to);
        $trend = $this->trend($ids, $month);
        $current = $trend->last();
        $previous = $trend->count() > 1 ? $trend->get($trend->count() - 2) : null;
        $total = (int) $rows->sum('minutes');

        return [
            'cards' => [
                'totalMinutes' => $total,
                'previousTotalMinutes' => $previous['minutes'] ?? null,
                'billablePercent' => $current['billablePercent'],
                'previousBillablePercent' => $previous['billablePercent'] ?? null,
                'peopleLogging' => $this->peopleLogging($ids, $people->keys(), $from, $to),
                'peopleTotal' => $people->count(),
            ],
            'projects' => $this->projects($managed, $rows, $total),
            'activities' => $this->activities($rows),
            'trend' => $trend->values()->all(),
            'approval' => $this->company->approval(
                User::query()->approvableBy($manager)->pluck('name', 'id'),
                $month,
                $today,
            ),
            'attention' => $this->attention($managed, $people, $rows, $today, $from),
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ];
    }

    /**
     * Limit a query on `projects as p` to the managed projects and their sub-projects.
     *
     * @param  list<int>  $ids
     */
    private function onlyManaged(QueryBuilder $query, array $ids): QueryBuilder
    {
        if ($ids === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereRaw('coalesce(p.parent_id, p.id) in ('.implode(',', array_fill(0, count($ids), '?')).')', $ids);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, object{project_id: int, activity_id: int, billable: bool, minutes: int}>
     */
    private function rows(array $ids, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $query = DB::table('time_entries as te')
            ->join('projects as p', 'p.id', '=', 'te.project_id')
            ->whereBetween('te.date', [$from->toDateString(), $to->toDateString()])
            ->groupByRaw('coalesce(p.parent_id, p.id), te.activity_id, te.billable')
            ->selectRaw('coalesce(p.parent_id, p.id) as project_id, te.activity_id, te.billable, sum(te.duration_minutes) as minutes');

        return $this->onlyManaged($query, $ids)->get()->map(fn ($row) => (object) [
            'project_id' => (int) $row->project_id,
            'activity_id' => (int) $row->activity_id,
            'billable' => (bool) $row->billable,
            'minutes' => (int) $row->minutes,
        ]);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, array{month: string, label: string, minutes: int, billableMinutes: int, billablePercent: int|null}>
     */
    private function trend(array $ids, CarbonImmutable $month): Collection
    {
        $first = $month->startOfMonth()->subMonthsNoOverflow(self::TREND_MONTHS - 1);

        $query = DB::table('time_entries as te')
            ->join('projects as p', 'p.id', '=', 'te.project_id')
            ->whereBetween('te.date', [$first->toDateString(), $month->endOfMonth()->toDateString()])
            ->groupBy('te.date', 'te.billable')
            ->selectRaw('te.date, te.billable, sum(te.duration_minutes) as minutes');

        $perMonth = $this->onlyManaged($query, $ids)->get()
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
     * @param  list<int>  $ids
     * @param  Collection<int, int>  $peopleIds
     */
    private function peopleLogging(array $ids, Collection $peopleIds, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $query = DB::table('time_entries as te')
            ->join('projects as p', 'p.id', '=', 'te.project_id')
            ->whereBetween('te.date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('te.user_id', $peopleIds);

        return $this->onlyManaged($query, $ids)->distinct()->count('te.user_id');
    }

    /**
     * @param  Collection<int, Project>  $managed
     * @param  Collection<int, object>  $rows
     * @return list<array<string, mixed>>
     */
    private function projects(Collection $managed, Collection $rows, int $total): array
    {
        $team = DB::table('project_user')
            ->whereIn('project_id', $managed->modelKeys())
            ->where('is_manager', false)
            ->selectRaw('project_id, count(*) as people')
            ->groupBy('project_id')
            ->pluck('people', 'project_id');

        $byProject = $rows->groupBy('project_id');

        return $managed->map(function (Project $project) use ($byProject, $team, $total) {
            $entries = $byProject->get($project->getKey(), collect());
            $minutes = (int) $entries->sum('minutes');

            return [
                'id' => $project->getKey(),
                'name' => $project->name,
                'isActive' => (bool) $project->is_active,
                'minutes' => $minutes,
                'billableMinutes' => (int) $entries->where('billable', true)->sum('minutes'),
                'share' => $total === 0 ? 0 : (int) round($minutes / $total * 100),
                'people' => (int) ($team[$project->getKey()] ?? 0),
            ];
        })->sortByDesc('minutes')->values()->all();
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
        ])->sortByDesc('minutes')->take(self::TOP_ACTIVITIES)->values();

        $names = DB::table('activities')->whereIn('id', $grouped->pluck('id'))->pluck('name', 'id');

        return $grouped->map(fn (array $activity) => $activity + ['name' => $names[$activity['id']] ?? '–'])->all();
    }

    /**
     * Exceptions only. "No time" is judged on all of a person's time, and only the count of
     * weekdays is shown, nothing about other projects.
     *
     * @param  Collection<int, Project>  $managed
     * @param  Collection<int, string>  $people
     * @param  Collection<int, object>  $rows
     * @return array<string, mixed>
     */
    private function attention(Collection $managed, Collection $people, Collection $rows, CarbonImmutable $today, CarbonImmutable $month): array
    {
        $ids = $managed->modelKeys();
        $active = $managed->where('is_active', true);
        $since = $today->subDays(self::QUIET_DAYS);

        $editQuery = DB::table('previous_month_changes as c')
            ->join('projects as p', 'p.id', '=', 'c.project_id')
            ->where('c.created_at', '>=', $since->toDateString());

        $withTime = DB::table('time_entries as te')
            ->join('projects as p', 'p.id', '=', 'te.project_id')
            ->where('te.date', '>=', $since->toDateString())
            ->selectRaw('distinct coalesce(p.parent_id, p.id) as project_id');

        $quiet = $active->pluck('id')->diff($this->onlyManaged($withTime, $ids)->pluck('project_id'));

        $withPeople = DB::table('project_user')->whereIn('project_id', $active->modelKeys())->where('is_manager', false)->distinct()->pluck('project_id');

        $name = fn (Collection $projects) => $managed->whereIn('id', $projects->all())->sortBy('name')
            ->map(fn (Project $project) => ['id' => $project->getKey(), 'name' => $project->name])->values()->all();

        return [
            'missingTime' => $this->company->missingTime($people, $today),
            'longDays' => $this->longDays->openCount($people, $month),
            'editedEndedMonths' => $this->onlyManaged($editQuery, $ids)->count(),
            'projectsWithoutPeople' => $name($active->pluck('id')->diff($withPeople)),
            'quietProjects' => $name($quiet),
            'inactiveWithTime' => $name($managed->where('is_active', false)->pluck('id')->intersect($rows->pluck('project_id')->unique())),
            'quietDays' => self::QUIET_DAYS,
        ];
    }
}
