<?php

namespace App\Http\Controllers;

use App\Models\OutgoingEmail;
use App\Models\User;
use App\Services\CompanyOverview;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * People with several weekdays without time: who they are, which days, and a reminder email.
 * The Owner and Admins see everyone expected to log time; a manager sees the people on the
 * projects they manage.
 */
class MissingTimeController extends Controller
{
    /**
     * The subject of the reminder; it also tells whether one was already written today.
     */
    public const REMINDER_SUBJECT = 'Reminder: please add your time';

    public function __construct(private CompanyOverview $overview) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $actor = $request->user();
        $today = now()->startOfDay()->toImmutable();

        $people = User::query()->approvableBy($actor)->orderBy('name')->pluck('name', 'id');
        $missing = $this->overview->missingDays($people, $today);

        $lastLogged = DB::table('time_entries')
            ->whereIn('user_id', array_keys($missing))
            ->groupBy('user_id')
            ->selectRaw('user_id, max(date) as last_date')
            ->pluck('last_date', 'user_id');

        $reminded = $this->remindedToday(array_keys($missing));

        return Inertia::render('missing-time/index', [
            'canOpenTimesheet' => $actor->hasAdminAccess(),
            'people' => collect($missing)->map(fn (array $dates, int $id) => [
                'id' => $id,
                'name' => $people[$id],
                'dates' => $dates,
                'lastLogged' => isset($lastLogged[$id]) ? CarbonImmutable::parse($lastLogged[$id])->toDateString() : null,
                'remindedToday' => in_array($id, $reminded, true),
            ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
        ]);
    }

    /**
     * Write a reminder email for the person, at most one a day. The outgoing emails cron sends it.
     */
    public function remind(Request $request, User $person): RedirectResponse
    {
        Gate::authorize('remindMissingTime', $person);

        $actor = $request->user();
        $today = now()->startOfDay()->toImmutable();

        $dates = $this->overview->missingDays(collect([$person->getKey() => $person->name]), $today)[$person->getKey()] ?? [];

        if ($dates === []) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __(':person has no missing time any more.', ['person' => $person->name])]);

            return back();
        }

        if ($this->remindedToday([$person->getKey()]) !== []) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('A reminder was already written for :person today.', ['person' => $person->name])]);

            return back();
        }

        OutgoingEmail::create([
            'subject' => self::REMINDER_SUBJECT,
            'user_id' => $person->getKey(),
            'to_email' => [$person->email],
            'html_body' => view('emails.missing-time-reminder', [
                'name' => $person->name,
                'days' => collect($dates)->map(fn (string $date) => CarbonImmutable::parse($date)->format('D j M'))->all(),
                'link' => route('timesheet.index', ['date' => $dates[0]]),
                'requestedBy' => $actor->name,
            ])->render(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reminder written for :person. It is sent within a few minutes (not sent in Test mode).', ['person' => $person->name])]);

        return back();
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function remindedToday(array $ids): array
    {
        return OutgoingEmail::query()
            ->whereIn('user_id', $ids)
            ->where('subject', self::REMINDER_SUBJECT)
            ->where('created_at', '>=', now()->startOfDay())
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
