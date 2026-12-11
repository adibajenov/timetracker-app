<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\MonthApproval;
use App\Models\OutgoingEmail;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The recurring reports for Managers and Admins. writeEmails() only writes the emails to the
 * outgoing_emails table; OutgoingEmailSender sends them afterwards.
 *
 * Admins get everyone (the Owner does not track time and is left out); a Manager gets the
 * people on the projects they manage, once each. Someone who is both gets one email with the
 * Admin scope. A recipient with nothing to report gets no email, and running a report twice
 * for the same period never writes a second copy.
 */
class ScheduledReports
{
    public const WEEKLY = 'weekly';

    public const MONTHLY = 'monthly';

    public const WEEKLY_MINIMUM_MINUTES = 40 * 60;

    public const MINUTES_PER_DAY = 8 * 60;

    /**
     * Write the report emails of the given kind (weekly or monthly) to the database and
     * return how many were written.
     */
    public function writeEmails(string $kind): int
    {
        $today = now()->startOfDay()->toImmutable();

        return match ($kind) {
            self::WEEKLY => $this->weekly($today),
            self::MONTHLY => $this->monthly($today),
        };
    }

    /**
     * Last week (Monday to Sunday): people with less than 40 hours.
     */
    private function weekly(CarbonImmutable $today): int
    {
        $from = $today->startOfWeek(CarbonImmutable::MONDAY)->subWeek();
        $to = $from->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();

        $logged = $this->logged($from, $to);

        $short = $this->people($to)
            ->filter(fn (User $person) => ($logged[$person->getKey()] ?? 0) < self::WEEKLY_MINIMUM_MINUTES)
            ->map(fn (User $person) => [$person->name, $this->hours($logged[$person->getKey()] ?? 0), $this->hours(self::WEEKLY_MINIMUM_MINUTES)]);

        $subject = __('Weekly time report: :from – :to', ['from' => $from->format('j M'), 'to' => $to->format('j M Y')]);

        return $this->write($subject, __('People with less than 40 hours last week (:from – :to).', ['from' => $from->format('j M'), 'to' => $to->format('j M Y')]), $this->people($to), function (Collection $scope) use ($short) {
            $rows = $short->filter(fn (array $row, int $id) => $scope->has($id))->values()->all();

            return $rows === [] ? [] : [[
                'heading' => __('Less than 40 hours'),
                'columns' => [__('Person'), __('Logged (h)'), __('Expected (h)')],
                'rows' => $rows,
            ]];
        });
    }

    /**
     * The previous month: people who have not logged the expected hours (weekdays x 8 h) and
     * people whose month is not approved yet.
     */
    private function monthly(CarbonImmutable $today): int
    {
        $from = $today->startOfMonth()->subMonthNoOverflow();
        $to = $from->endOfMonth()->startOfDay();

        $logged = $this->logged($from, $to);
        $approved = MonthApproval::query()->whereDate('month', $from)->where('approved', true)->pluck('user_id')->flip();
        $people = $this->people($to);

        $short = $people
            ->map(fn (User $person) => [$person, $this->expectedMinutes($person, $from, $to)])
            ->filter(fn (array $pair) => ($logged[$pair[0]->getKey()] ?? 0) < $pair[1])
            ->mapWithKeys(fn (array $pair) => [$pair[0]->getKey() => [$pair[0]->name, $this->hours($logged[$pair[0]->getKey()] ?? 0), $this->hours($pair[1])]]);

        $waiting = $people
            ->reject(fn (User $person) => $approved->has($person->getKey()))
            ->map(fn (User $person) => [$person->name, $this->hours($logged[$person->getKey()] ?? 0)]);

        $label = $from->format('F Y');

        return $this->write(__('Monthly time report: :month', ['month' => $label]), __('Time for :month.', ['month' => $label]), $people, function (Collection $scope) use ($short, $waiting) {
            $sections = [];

            if ($rows = $short->filter(fn ($row, int $id) => $scope->has($id))->values()->all()) {
                $sections[] = ['heading' => __('Time not completed'), 'columns' => [__('Person'), __('Logged (h)'), __('Expected (h)')], 'rows' => $rows];
            }

            if ($rows = $waiting->filter(fn ($row, int $id) => $scope->has($id))->values()->all()) {
                $sections[] = ['heading' => __('Month waiting for approval'), 'columns' => [__('Person'), __('Logged (h)')], 'rows' => $rows];
            }

            return $sections;
        });
    }

    /**
     * Write one email per recipient whose scope has something to report.
     *
     * @param  Collection<int, User>  $people  everyone the report can cover, keyed by id
     * @param  callable(Collection<int, User>): list<array<string, mixed>>  $sections
     */
    private function write(string $subject, string $intro, Collection $people, callable $sections): int
    {
        $written = 0;

        foreach ($this->recipients() as $recipient) {
            $scope = $recipient->hasAdminAccess()
                ? $people
                : $people->only(User::query()->approvableBy($recipient)->pluck('id')->all());

            $content = $sections($scope);

            $exists = OutgoingEmail::query()->where('user_id', $recipient->getKey())->where('subject', $subject)->exists();

            if ($content === [] || $exists) {
                continue;
            }

            OutgoingEmail::create([
                'subject' => $subject,
                'user_id' => $recipient->getKey(),
                'to_email' => [$recipient->email],
                'html_body' => view('emails.time-report', ['name' => $recipient->name, 'intro' => $intro, 'sections' => $content])->render(),
            ]);

            $written++;
        }

        return $written;
    }

    /**
     * Admins, and everyone who manages at least one project. The Owner is not included.
     *
     * @return Collection<int, User>
     */
    private function recipients(): Collection
    {
        return User::query()
            ->where('role', '!=', UserRole::Owner->value)
            ->where(fn ($query) => $query
                ->where('role', UserRole::Admin->value)
                ->orWhereHas('projects', fn ($projects) => $projects->where('project_user.is_manager', true)))
            ->orderBy('name')
            ->get();
    }

    /**
     * The people who are expected to track time and were already around at the end of the period, keyed by id.
     * A person counts from the day the account was created or from their first time entry,
     * whichever is earlier (so seeded or imported history is not ignored). Each person gets a
     * joined_on date for the expected-hours count.
     *
     * @return Collection<int, User>
     */
    private function people(CarbonImmutable $periodEnd): Collection
    {
        $firstEntries = TimeEntry::query()
            ->selectRaw('user_id, min(date) as first_date')
            ->groupBy('user_id')
            ->pluck('first_date', 'user_id');

        return User::query()
            ->expectedToTrackTime()
            ->orderBy('name')
            ->get()
            ->each(function (User $person) use ($firstEntries) {
                $joined = $person->created_at->toImmutable()->startOfDay();
                $first = $firstEntries->get($person->getKey());

                $person->setAttribute('joined_on', $first === null ? $joined : $joined->min(CarbonImmutable::parse($first)->startOfDay()));
            })
            ->filter(fn (User $person) => $person->getAttribute('joined_on')->lte($periodEnd))
            ->keyBy('id')
            ->toBase();
    }

    /**
     * Minutes logged per person in the period.
     *
     * @return array<int, int>
     */
    private function logged(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return TimeEntry::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('user_id, sum(duration_minutes) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Weekdays in the period (counted from the day the person joined) x 8 hours.
     */
    private function expectedMinutes(User $person, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $start = $person->getAttribute('joined_on')->max($from);
        $weekdays = 0;

        for ($day = $start; $day->lte($to); $day = $day->addDay()) {
            if ($day->isWeekday()) {
                $weekdays++;
            }
        }

        return $weekdays * self::MINUTES_PER_DAY;
    }

    private function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, '.', '');
    }
}
