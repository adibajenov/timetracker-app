<?php

namespace App\Http\Controllers;

use App\Models\LongDayReview;
use App\Models\OutgoingEmail;
use App\Models\User;
use App\Services\LongDays;
use App\Services\TimeEntryService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Long days: days above the overtime limit, with the actions available on each one. The Owner
 * and Admins see everyone expected to log time; a manager sees the people on their projects.
 */
class LongDaysController extends Controller
{
    public function __construct(private LongDays $longDays) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $today = now()->startOfDay()->toImmutable();

        $input = $request->validate(['month' => ['nullable', 'date_format:Y-m', 'before_or_equal:'.$today->format('Y-m')]]);
        $month = CarbonImmutable::createFromFormat('Y-m-d', ($input['month'] ?? $today->format('Y-m')).'-01')->startOfDay();

        return Inertia::render('long-days/index', [
            'canOpenTimesheet' => $request->user()->hasAdminAccess(),
            'limitHours' => TimeEntryService::OVERTIME_MINUTES / 60,
            'month' => [
                'value' => $month->format('Y-m'),
                'label' => $month->format('F Y'),
                'previous' => $month->subMonthNoOverflow()->format('Y-m'),
                'next' => $month->lt($today->startOfMonth()) ? $month->addMonthNoOverflow()->format('Y-m') : null,
            ],
            'days' => $this->longDays->rows($request->user(), $month),
        ]);
    }

    /**
     * Mark the day as correct. It counts as reviewed until the day's total changes.
     */
    public function review(Request $request, User $person, string $date): RedirectResponse
    {
        Gate::authorize('manageLongDay', $person);

        $day = CarbonImmutable::parse($date)->startOfDay();
        $minutes = $this->longDays->minutesOn($person, $day);

        if ($minutes <= TimeEntryService::OVERTIME_MINUTES) {
            return $this->notLong($person);
        }

        LongDayReview::updateOrCreate(
            ['user_id' => $person->getKey(), 'date' => $day->toDateString()],
            ['minutes' => $minutes, 'reviewed_by' => $request->user()->getKey()],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':day for :person is marked as correct.', ['day' => $day->format('D j M'), 'person' => $person->name])]);

        return back();
    }

    /**
     * Take the "correct" mark off the day.
     */
    public function unreview(Request $request, User $person, string $date): RedirectResponse
    {
        Gate::authorize('manageLongDay', $person);

        LongDayReview::query()
            ->where('user_id', $person->getKey())
            ->where('date', CarbonImmutable::parse($date)->toDateString())
            ->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The mark was removed.')]);

        return back();
    }

    /**
     * Write an email asking the person to check the day, once per person and day. The outgoing
     * emails cron sends it.
     */
    public function check(Request $request, User $person, string $date): RedirectResponse
    {
        Gate::authorize('manageLongDay', $person);

        $day = CarbonImmutable::parse($date)->startOfDay();
        $minutes = $this->longDays->minutesOn($person, $day);

        if ($minutes <= TimeEntryService::OVERTIME_MINUTES) {
            return $this->notLong($person);
        }

        $subject = LongDays::checkSubject($day);

        if (OutgoingEmail::query()->where('user_id', $person->getKey())->where('subject', $subject)->exists()) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __(':person was already asked to check this day.', ['person' => $person->name])]);

            return back();
        }

        OutgoingEmail::create([
            'subject' => $subject,
            'user_id' => $person->getKey(),
            'to_email' => [$person->email],
            'html_body' => view('emails.check-long-day', [
                'name' => $person->name,
                'day' => $day->format('l j M Y'),
                'total' => sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60),
                'limit' => (TimeEntryService::OVERTIME_MINUTES / 60).'h',
                'link' => route('timesheet.index', ['date' => $day->toDateString()]),
                'requestedBy' => $request->user()->name,
            ])->render(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('An email asking :person to check this day was written. It is sent within a few minutes (not sent in Test mode).', ['person' => $person->name])]);

        return back();
    }

    private function notLong(User $person): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'warning', 'message' => __('That day is not above the limit any more.')]);

        return back();
    }
}
