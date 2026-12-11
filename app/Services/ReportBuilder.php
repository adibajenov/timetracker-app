<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Project;
use App\Models\User;
use App\Support\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the numbers of the Report page. Every query is limited to the time the signed-in person
 * may see: everything for the Owner and Admins; for a manager the time booked on the projects
 * they manage plus their own; for everyone else their own time.
 */
class ReportBuilder
{
    public const DETAILS_PER_PAGE = 50;

    /**
     * The time entries the person may see inside the period and filters, with the names needed
     * to show them.
     */
    public function query(User $actor, ReportFilters $filters): Builder
    {
        $query = DB::table('time_entries as te')
            ->join('users as u', 'u.id', '=', 'te.user_id')
            ->join('projects as p', 'p.id', '=', 'te.project_id')
            ->leftJoin('projects as pp', 'pp.id', '=', 'p.parent_id')
            ->join('activities as a', 'a.id', '=', 'te.activity_id')
            ->select([
                'te.id', 'te.date', 'te.user_id', 'u.name as user_name',
                'te.project_id', 'p.name as project_name', 'p.parent_id', 'pp.name as parent_name',
                'p.is_active as project_active', 'pp.is_active as parent_active', 'p.is_system as project_system',
                'te.activity_id', 'a.name as activity_name',
                'te.duration_minutes as minutes', 'te.billable', 'te.notes',
            ])
            ->where('te.date', '>=', $filters->from->toDateString())
            ->where('te.date', '<=', $filters->to->toDateString());

        $this->scopeTo($query, $actor);

        if ($filters->person !== null && $this->canFilterByPerson($actor)) {
            $query->where('te.user_id', $filters->person);
        }

        if ($filters->project !== null) {
            $query->where(fn ($inner) => $inner->where('te.project_id', $filters->project)->orWhere('p.parent_id', $filters->project));
        }

        if ($filters->subProject !== null) {
            $query->where('te.project_id', $filters->subProject);
        }

        if ($filters->activity !== null) {
            $query->where('te.activity_id', $filters->activity);
        }

        if ($filters->billing !== 'all') {
            $query->where('te.billable', $filters->billing === 'billable');
        }

        if ($filters->approval !== 'all') {
            $approved = fn ($exists) => $exists
                ->select(DB::raw('1'))
                ->from('month_approvals as mo')
                ->whereColumn('mo.user_id', 'te.user_id')
                ->where('mo.approved', true)
                ->whereRaw('mo.month = '.$this->monthStart('te.date'));

            $filters->approval === 'approved'
                ? $query->whereExists($approved)
                : $query->whereNotExists($approved);
        }

        return $query;
    }

    /**
     * Total, billable and non-billable minutes and the number of entries.
     *
     * @return array{total: int, billable: int, nonBillable: int, entries: int}
     */
    public function summary(User $actor, ReportFilters $filters): array
    {
        $aggregate = $this->aggregateQuery($actor, $filters)->first();

        return [
            'entries' => (int) $aggregate->entries,
            'total' => (int) $aggregate->total,
            'billable' => (int) $aggregate->billable,
            'nonBillable' => (int) $aggregate->total - (int) $aggregate->billable,
        ];
    }

    /**
     * The rows grouped by one or two levels, each with billable, non-billable and total minutes.
     *
     * @return list<array<string, mixed>>
     */
    public function groups(User $actor, ReportFilters $filters): array
    {
        $rows = $this->query($actor, $filters)->orderBy('te.date')->orderBy('te.id')->get();

        $first = $this->bucket($rows, $filters->group, $filters);

        $groups = [];

        foreach ($first as $key => $members) {
            $group = $this->totals($members) + ['key' => (string) $key, 'label' => $this->label($members->first(), $filters->group, $filters), 'badge' => $this->badge($members->first(), $filters->group)];

            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * The individual entries, 50 per page, oldest first, with their approval status.
     */
    public function details(User $actor, ReportFilters $filters, ?CarbonImmutable $day = null): LengthAwarePaginator
    {
        $query = $this->query($actor, $filters);

        if ($day !== null) {
            $query->where('te.date', $day->toDateString());
        }

        $page = $query->orderBy('te.date')->orderBy('te.id')->paginate(self::DETAILS_PER_PAGE)->withQueryString();

        $approved = $this->approvedMonths($page->getCollection());

        $page->setCollection($page->getCollection()->map(fn (object $row) => [
            'id' => $row->id,
            'date' => CarbonImmutable::parse($row->date)->format('j M Y'),
            'person' => $row->user_name,
            'project' => $row->parent_id === null ? $row->project_name : $row->parent_name,
            'subProject' => $row->parent_id === null ? null : $row->project_name,
            'activity' => $row->activity_name,
            'billable' => (bool) $row->billable,
            'approved' => isset($approved[$row->user_id.'|'.CarbonImmutable::parse($row->date)->format('Y-m')]),
            'minutes' => (int) $row->minutes,
            'notes' => $row->notes,
        ]));

        return $page;
    }

    /**
     * The minutes per day (total and billable) inside the period, for the calendar view.
     *
     * @return Collection<string, array{total: int, billable: int}>
     */
    public function perDay(User $actor, ReportFilters $filters): Collection
    {
        return $this->query($actor, $filters)->get()
            ->groupBy(fn (object $row) => CarbonImmutable::parse($row->date)->toDateString())
            ->map(fn (Collection $rows) => [
                'total' => (int) $rows->sum('minutes'),
                'billable' => (int) $rows->where('billable', true)->sum('minutes'),
            ]);
    }

    /**
     * The people, projects, sub-projects and activities the person may pick in the filters.
     *
     * @return array<string, mixed>
     */
    public function options(User $actor, ReportFilters $filters): array
    {
        $projects = Project::query()
            ->whereNull('parent_id')
            ->when(! $actor->hasAdminAccess(), fn ($query) => $query->whereHas('people', fn ($people) => $people->whereKey($actor->getKey())))
            ->orderByDesc('is_system')->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $people = [];

        if ($this->canFilterByPerson($actor)) {
            $people = User::query()
                ->when(! $actor->hasAdminAccess(), fn ($query) => $query->where(fn ($inner) => $inner
                    ->whereKey($actor->getKey())
                    ->orWhereHas('projects', fn ($projects) => $projects->whereIn('projects.id', $actor->managedProjects()->select('projects.id')))))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $person) => ['id' => $person->getKey(), 'name' => $person->name])
                ->all();
        }

        return [
            'people' => $people,
            'projects' => $projects->map(fn (Project $project) => ['id' => $project->getKey(), 'name' => $project->name, 'inactive' => ! $project->is_active])->all(),
            'subProjects' => $filters->project === null ? [] : Project::query()
                ->where('parent_id', $filters->project)
                ->whereIn('parent_id', $projects->modelKeys())
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn (Project $sub) => ['id' => $sub->getKey(), 'name' => $sub->name])->all(),
            'activities' => Activity::query()->visibleTo($actor)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Activity $activity) => ['id' => $activity->getKey(), 'name' => $activity->name])->all(),
        ];
    }

    public function canFilterByPerson(User $actor): bool
    {
        return $actor->hasAdminAccess() || $actor->managesAnyProject();
    }

    /**
     * An aggregate-only version of the query (count, total, billable), without the row columns.
     */
    private function aggregateQuery(User $actor, ReportFilters $filters): Builder
    {
        return DB::query()->fromSub($this->query($actor, $filters), 'r')
            ->selectRaw('count(*) as entries, coalesce(sum(r.minutes), 0) as total, coalesce(sum(case when r.billable then r.minutes else 0 end), 0) as billable');
    }

    /**
     * Limit the query to the time the person may see.
     */
    private function scopeTo(Builder $query, User $actor): void
    {
        if ($actor->hasAdminAccess()) {
            return;
        }

        $managed = $actor->managedProjects()->pluck('projects.id');

        $query->where(function ($inner) use ($actor, $managed) {
            $inner->where('te.user_id', $actor->getKey());

            if ($managed->isNotEmpty()) {
                $inner->orWhereIn('te.project_id', $managed)->orWhereIn('p.parent_id', $managed);
            }
        });
    }

    /**
     * Group rows by one dimension, keeping the order of first appearance sorted by label.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<string, Collection<int, object>>
     */
    private function bucket(Collection $rows, string $dimension, ReportFilters $filters): Collection
    {
        return $rows
            ->groupBy(fn (object $row) => $this->key($row, $dimension, $filters))
            ->sortKeys();
    }

    private function key(object $row, string $dimension, ReportFilters $filters): string
    {
        return match ($dimension) {
            'resource' => $row->user_name."\t".$row->user_id,
            'activity' => $row->activity_name."\t".$row->activity_id,
            'sub_project' => $row->parent_id === null ? "\t" : $row->parent_name.' › '.$row->project_name."\t".$row->project_id,
            'period' => match ($filters->period) {
                'week' => CarbonImmutable::parse($row->date)->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
                'month' => CarbonImmutable::parse($row->date)->format('Y-m'),
                default => CarbonImmutable::parse($row->date)->toDateString(),
            },
            default => $filters->rollup || $row->parent_id === null
                ? ($row->parent_id === null ? $row->project_name."\t".$row->project_id : $row->parent_name."\t".$row->parent_id)
                : $row->parent_name.' › '.$row->project_name."\t".$row->project_id,
        };
    }

    private function label(object $row, string $dimension, ReportFilters $filters): string
    {
        return match ($dimension) {
            'resource' => $row->user_name,
            'activity' => $row->activity_name,
            'sub_project' => $row->parent_id === null ? '(no sub-project)' : $row->parent_name.' › '.$row->project_name,
            'period' => match ($filters->period) {
                'week' => 'Week of '.CarbonImmutable::parse($row->date)->startOfWeek(CarbonImmutable::MONDAY)->format('j M Y'),
                'month' => CarbonImmutable::parse($row->date)->format('F Y'),
                default => CarbonImmutable::parse($row->date)->format('D j M Y'),
            },
            default => $filters->rollup || $row->parent_id === null
                ? ($row->parent_id === null ? $row->project_name : $row->parent_name)
                : $row->parent_name.' › '.$row->project_name,
        };
    }

    /**
     * A small marker next to a group: System for Internal, Inactive for an inactive project.
     */
    private function badge(object $row, string $dimension): ?string
    {
        if (! in_array($dimension, ['project', 'sub_project'], true)) {
            return null;
        }

        if ($row->parent_id === null ? $row->project_system : false) {
            return 'System';
        }

        $inactive = ! $row->project_active || ($row->parent_id !== null && ! $row->parent_active);

        return $inactive ? 'Inactive' : null;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{billable: int, nonBillable: int, total: int}
     */
    private function totals(Collection $rows): array
    {
        $total = (int) $rows->sum('minutes');
        $billable = (int) $rows->where('billable', true)->sum('minutes');

        return ['billable' => $billable, 'nonBillable' => $total - $billable, 'total' => $total];
    }

    /**
     * Which (person, month) pairs among the rows are approved, as "userId|YYYY-MM" keys.
     *
     * @param  Collection<int, object>  $rows
     * @return array<string, true>
     */
    private function approvedMonths(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $approved = [];

        DB::table('month_approvals')
            ->whereIn('user_id', $rows->pluck('user_id')->unique())
            ->where('approved', true)
            ->get(['user_id', 'month'])
            ->each(function (object $approval) use (&$approved) {
                $approved[$approval->user_id.'|'.CarbonImmutable::parse($approval->month)->format('Y-m')] = true;
            });

        return $approved;
    }

    /**
     * SQL for the first day of the month of a date column, for the database in use.
     */
    private function monthStart(string $column): string
    {
        return match (DB::getDriverName()) {
            'mysql', 'mariadb' => "DATE_FORMAT({$column}, '%Y-%m-01')",
            'pgsql' => "date_trunc('month', {$column})::date",
            default => "date({$column}, 'start of month')",
        };
    }
}
