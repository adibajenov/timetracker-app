<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\MonthApproval;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\AuditLogPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What the personal Dashboard shows beyond the entry form and the totals: month status,
 * progress against the expected hours, the days of the month, vacation, shortcuts for quick
 * entry and what other people changed in the person's time. Only the person's own data.
 */
class PersonalOverview
{
    /**
     * Hours expected on a weekday, used for the progress figure (no per-person setting).
     */
    public const HOURS_PER_DAY = 8;

    public const SHORTCUT_DAYS = 60;

    public const SHORTCUTS = 3;

    public const REPEAT_LOOKBACK_DAYS = 14;

    public const CHANGE_DAYS = 30;

    public const CHANGES_LISTED = 5;

    public const VACATION_ACTIVITY = 'Vacation';

    public function __construct(private AuditLogPresenter $presenter) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, CarbonImmutable $today, CarbonImmutable $day): array
    {
        $monthStart = $today->startOfMonth();
        $logged = $this->loggedMinutesByDay($user, $monthStart, $monthStart->endOfMonth()->startOfDay());

        return [
            'status' => $this->status($user, $today),
            'progress' => $this->progress($monthStart, $today, $logged),
            'days' => $this->days($monthStart, $today, $logged),
            'vacation' => $this->vacation($user, $today),
            'shortcuts' => $this->shortcuts($user, $today),
            'repeat' => $this->repeat($user, $today, $day),
            'changesByOthers' => $this->changesByOthers($user, $today),
            'hoursPerDay' => self::HOURS_PER_DAY,
        ];
    }

    /**
     * @return array<string, int> minutes per date (Y-m-d)
     */
    private function loggedMinutesByDay(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('time_entries')
            ->where('user_id', $user->getKey())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('date')
            ->selectRaw('date, sum(duration_minutes) as minutes')
            ->get()
            ->mapWithKeys(fn ($row) => [CarbonImmutable::parse($row->date)->toDateString() => (int) $row->minutes])
            ->all();
    }

    /**
     * @return array{current: array{label: string}, previous: array{label: string, approved: bool, editableUntil: string|null}}
     */
    private function status(User $user, CarbonImmutable $today): array
    {
        $previous = $today->startOfMonth()->subMonthNoOverflow();
        $approved = MonthApproval::isApproved($user, $previous);

        return [
            'current' => ['label' => $today->format('F Y')],
            'previous' => [
                'label' => $previous->format('F Y'),
                'approved' => $approved,
                'editableUntil' => $approved ? null : $today->endOfMonth()->format('j M'),
            ],
        ];
    }

    /**
     * @param  array<string, int>  $logged
     * @return array{expectedMinutes: int, loggedMinutes: int, percent: int}
     */
    private function progress(CarbonImmutable $monthStart, CarbonImmutable $today, array $logged): array
    {
        $weekdays = 0;
        $minutes = 0;

        for ($day = $monthStart; $day->lte($today); $day = $day->addDay()) {
            if ($day->isWeekday()) {
                $weekdays++;
            }

            $minutes += $logged[$day->toDateString()] ?? 0;
        }

        $expected = $weekdays * self::HOURS_PER_DAY * 60;

        return [
            'expectedMinutes' => $expected,
            'loggedMinutes' => $minutes,
            'percent' => $expected === 0 ? 0 : min(100, (int) round($minutes / $expected * 100)),
        ];
    }

    /**
     * @param  array<string, int>  $logged
     * @return list<array{date: string, day: int, state: string, minutes: int}>
     */
    private function days(CarbonImmutable $monthStart, CarbonImmutable $today, array $logged): array
    {
        $days = [];

        for ($day = $monthStart; $day->isSameMonth($monthStart); $day = $day->addDay()) {
            if (! $day->isWeekday()) {
                continue;
            }

            $minutes = $logged[$day->toDateString()] ?? 0;

            $days[] = [
                'date' => $day->toDateString(),
                'day' => $day->day,
                'state' => match (true) {
                    $day->isSameDay($today) => 'today',
                    $day->gt($today) => 'future',
                    $minutes > 0 => 'logged',
                    default => 'gap',
                },
                'minutes' => $minutes,
            ];
        }

        return $days;
    }

    /**
     * Time on the Vacation activity this year: taken so far and planned for later dates.
     *
     * @return array{takenMinutes: int, plannedMinutes: int, takenDays: float, plannedDays: float}|null
     */
    private function vacation(User $user, CarbonImmutable $today): ?array
    {
        $activity = DB::table('activities')->where('name', self::VACATION_ACTIVITY)->value('id');

        if ($activity === null) {
            return null;
        }

        $year = DB::table('time_entries')
            ->where('user_id', $user->getKey())
            ->where('activity_id', $activity)
            ->whereBetween('date', [$today->startOfYear()->toDateString(), $today->endOfYear()->toDateString()])
            ->get(['date', 'duration_minutes']);

        $taken = (int) $year->filter(fn ($row) => CarbonImmutable::parse($row->date)->lte($today))->sum('duration_minutes');
        $planned = (int) $year->filter(fn ($row) => CarbonImmutable::parse($row->date)->gt($today))->sum('duration_minutes');
        $day = self::HOURS_PER_DAY * 60;

        return [
            'takenMinutes' => $taken,
            'plannedMinutes' => $planned,
            'takenDays' => round($taken / $day, 1),
            'plannedDays' => round($planned / $day, 1),
        ];
    }

    /**
     * The most used project and activity combinations of the last 60 days (ids only; the entry
     * form keeps the ones that are still available to the person).
     *
     * @return list<array{projectId: int, subProjectId: int|null, activityId: int}>
     */
    public function shortcuts(User $user, CarbonImmutable $today): array
    {
        return DB::table('time_entries as te')
            ->join('projects as p', 'p.id', '=', 'te.project_id')
            ->where('te.user_id', $user->getKey())
            ->whereBetween('te.date', [$today->subDays(self::SHORTCUT_DAYS)->toDateString(), $today->toDateString()])
            ->groupBy('te.project_id', 'p.parent_id', 'te.activity_id')
            ->selectRaw('te.project_id, p.parent_id, te.activity_id, count(*) as uses, max(te.date) as latest')
            ->orderByDesc('uses')->orderByDesc('latest')
            ->limit(self::SHORTCUTS)
            ->get()
            ->map(fn ($row) => [
                'projectId' => (int) ($row->parent_id ?? $row->project_id),
                'subProjectId' => $row->parent_id === null ? null : (int) $row->project_id,
                'activityId' => (int) $row->activity_id,
            ])->all();
    }

    /**
     * For a selected day without entries: the latest earlier day (within two weeks, not after
     * today) that has entries, so its entries can be copied.
     *
     * @return array{from: string, label: string, count: int, minutes: int}|null
     */
    public function repeat(User $user, CarbonImmutable $today, CarbonImmutable $day): ?array
    {
        if ($day->gt($today) || TimeEntry::query()->where('user_id', $user->getKey())->whereDate('date', $day)->exists()) {
            return null;
        }

        $source = TimeEntry::query()
            ->where('user_id', $user->getKey())
            ->whereDate('date', '<', $day)
            ->whereDate('date', '>=', $day->subDays(self::REPEAT_LOOKBACK_DAYS))
            ->max('date');

        if ($source === null) {
            return null;
        }

        $date = CarbonImmutable::parse($source)->startOfDay();
        $entries = TimeEntry::query()->where('user_id', $user->getKey())->whereDate('date', $date);

        return [
            'from' => $date->toDateString(),
            'label' => $date->format('D j M'),
            'count' => (clone $entries)->count(),
            'minutes' => (int) $entries->sum('duration_minutes'),
        ];
    }

    /**
     * What other people (for example an Admin) added, changed or deleted in the person's time in
     * the last 30 days. Only rows about this person.
     *
     * @return list<array{id: int, when: string, who: string|null, action: string, summary: string, change: string}>
     */
    private function changesByOthers(User $user, CarbonImmutable $today): array
    {
        $actions = [AuditAction::TimeEntryCreated->value, AuditAction::TimeEntryUpdated->value, AuditAction::TimeEntryDeleted->value];

        return AuditLog::query()
            ->with('actor')
            ->where('person_id', $user->getKey())
            ->where(fn ($query) => $query->whereNull('actor_id')->orWhere('actor_id', '!=', $user->getKey()))
            ->whereIn('action', $actions)
            ->where('created_at', '>=', $today->subDays(self::CHANGE_DAYS))
            ->latest('created_at')->latest('id')
            ->limit(self::CHANGES_LISTED)
            ->get()
            ->map(function (AuditLog $log) {
                $snapshot = $log->after ?? $log->before ?? [];
                $before = $log->before['minutes'] ?? null;
                $after = $log->after['minutes'] ?? null;

                return [
                    'id' => $log->getKey(),
                    'when' => $log->created_at->format('j M, H:i'),
                    'who' => $log->actor?->name,
                    'action' => $log->actionLabel(),
                    'summary' => implode(' · ', array_filter([
                        isset($snapshot['date']) ? CarbonImmutable::parse($snapshot['date'])->format('j M') : null,
                        $snapshot['project'] ?? null,
                        $snapshot['activity'] ?? null,
                    ])),
                    'change' => match (true) {
                        $before === null && $after !== null => '+'.$this->presenter->format('minutes', $after),
                        $before !== null && $after === null => '−'.$this->presenter->format('minutes', $before),
                        default => $this->presenter->format('minutes', $before).' → '.$this->presenter->format('minutes', $after),
                    },
                ];
            })->all();
    }
}
