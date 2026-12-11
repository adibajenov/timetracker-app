<?php

namespace App\Services;

use App\Models\LongDayReview;
use App\Models\OutgoingEmail;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Long days: days on which a person's time adds up to more than the overtime limit. A day that
 * someone checked and marked as correct is "reviewed" for as long as its total stays the same.
 */
class LongDays
{
    /**
     * The long days of the given people in a month.
     *
     * @param  Collection<int, string>  $people  Names keyed by person id.
     * @return list<array{userId: int, date: string, minutes: int, reviewed: bool, reviewedBy: string|null, reviewedAt: string|null}>
     */
    public function days(Collection $people, CarbonImmutable $month): array
    {
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();

        $rows = DB::table('time_entries')
            ->whereBetween('date', [$from, $to])
            ->whereIn('user_id', $people->keys())
            ->groupBy('user_id', 'date')
            ->havingRaw('sum(duration_minutes) > ?', [TimeEntryService::OVERTIME_MINUTES])
            ->selectRaw('user_id, date, sum(duration_minutes) as minutes')
            ->get();

        $reviews = LongDayReview::query()
            ->whereIn('user_id', $people->keys())
            ->whereBetween('date', [$from, $to])
            ->with('reviewer')
            ->get()
            ->keyBy(fn (LongDayReview $review) => $review->user_id.'|'.$review->date->toDateString());

        return $rows->map(function (object $row) use ($reviews) {
            $date = CarbonImmutable::parse($row->date)->toDateString();
            $review = $reviews->get($row->user_id.'|'.$date);
            $reviewed = $review !== null && $review->minutes === (int) $row->minutes;

            return [
                'userId' => (int) $row->user_id,
                'date' => $date,
                'minutes' => (int) $row->minutes,
                'reviewed' => $reviewed,
                'reviewedBy' => $reviewed ? $review->reviewer?->name : null,
                'reviewedAt' => $reviewed ? $review->updated_at->format('j M Y, H:i') : null,
            ];
        })->values()->all();
    }

    /**
     * How many long days of the given people in the month are still waiting for a check.
     *
     * @param  Collection<int, string>  $people
     */
    public function openCount(Collection $people, CarbonImmutable $month): int
    {
        return count(array_filter($this->days($people, $month), fn (array $day) => ! $day['reviewed']));
    }

    /**
     * The long days a person may act on, newest first, with the entries behind each day. A
     * manager sees the entries on the projects they manage (and their own); the rest of the
     * total is shown as minutes on other projects.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(User $actor, CarbonImmutable $month): array
    {
        $people = User::query()->approvableBy($actor)->pluck('name', 'id');
        $days = $this->days($people, $month);

        if ($days === []) {
            return [];
        }

        $managed = $actor->hasAdminAccess() ? null : $actor->managedProjects()->pluck('projects.id')->all();

        $entries = TimeEntry::query()
            ->whereIn('user_id', collect($days)->pluck('userId')->unique()->all())
            ->whereBetween('date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->with(['project.parent', 'activity'])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (TimeEntry $entry) => $entry->user_id.'|'.$entry->date->toDateString());

        $asked = $this->askedSubjects(collect($days)->pluck('userId')->unique()->all());

        return collect($days)->map(function (array $day) use ($people, $entries, $managed, $actor, $asked) {
            $all = $entries->get($day['userId'].'|'.$day['date'], collect());
            $visible = $managed === null || $actor->getKey() === $day['userId']
                ? $all
                : $all->filter(fn (TimeEntry $entry) => in_array($entry->project->parent_id ?? $entry->project_id, $managed, true));

            return [
                'id' => $day['userId'],
                'name' => $people[$day['userId']],
                'date' => $day['date'],
                'minutes' => $day['minutes'],
                'entries' => $visible->map(fn (TimeEntry $entry) => [
                    'id' => $entry->getKey(),
                    'project' => $entry->projectLabel(),
                    'activity' => $entry->activity->name,
                    'minutes' => $entry->duration_minutes,
                ])->values()->all(),
                'otherMinutes' => $day['minutes'] - (int) $visible->sum('duration_minutes'),
                'reviewed' => $day['reviewed'],
                'reviewedBy' => $day['reviewedBy'],
                'reviewedAt' => $day['reviewedAt'],
                'asked' => in_array($day['userId'].'|'.self::checkSubject(CarbonImmutable::parse($day['date'])), $asked, true),
            ];
        })->sortBy([['date', 'desc'], ['name', 'asc']])->values()->all();
    }

    /**
     * The total minutes a person has logged on a day.
     */
    public function minutesOn(User $person, CarbonImmutable $day): int
    {
        return (int) DB::table('time_entries')
            ->where('user_id', $person->getKey())
            ->whereDate('date', $day)
            ->sum('duration_minutes');
    }

    /**
     * The subject of the email asking a person to check a day; it also tells whether one was
     * already written for that person and day.
     */
    public static function checkSubject(CarbonImmutable $day): string
    {
        return __('Please check your time on :day', ['day' => $day->format('D j M Y')]);
    }

    /**
     * "user|subject" for every check email already written to these people.
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function askedSubjects(array $ids): array
    {
        return OutgoingEmail::query()
            ->whereIn('user_id', $ids)
            ->where('subject', 'like', __('Please check your time on').' %')
            ->get(['user_id', 'subject'])
            ->map(fn (OutgoingEmail $email) => $email->user_id.'|'.$email->subject)
            ->all();
    }
}
