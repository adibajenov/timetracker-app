<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\PreviousMonthChange;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use App\Notifications\PreviousMonthEdits;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The alert for changes to the previous month. Changes are recorded as they happen and
 * reported once at the end of the day: at most one email per recipient per day, with a
 * section for each edited person and project.
 */
class PreviousMonthAlerts
{
    /**
     * Remember a change to a time entry when it falls in the previous month. The Internal
     * project has no managers and sends no email.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(User $editor, TimeEntry $entry, string $action, ?array $before, ?array $after): void
    {
        $previous = now()->startOfMonth()->subMonthNoOverflow()->format('Y-m');

        $touchesPreviousMonth = collect([$before['date'] ?? null, $after['date'] ?? null])
            ->filter()
            ->contains(fn (string $date) => str_starts_with($date, $previous));

        if (! $touchesPreviousMonth) {
            return;
        }

        $entry->loadMissing('project');

        $project = $entry->project->parent_id === null ? $entry->project : $entry->project->parent()->withTrashed()->first();

        if ($project === null || $project->is_system) {
            return;
        }

        PreviousMonthChange::create([
            'user_id' => $entry->user_id,
            'project_id' => $project->getKey(),
            'editor_id' => $editor->getKey(),
            'action' => $action,
            'before' => $before,
            'after' => $after,
            'changed_on' => now()->toDateString(),
        ]);
    }

    /**
     * Send the emails for every change that has not been reported yet, and mark them sent.
     * Each recipient gets one combined email per day, with a section per edited person and
     * project. In test mode nothing is sent: the changes are only marked as sent. Returns the
     * number of emails sent (or that would have been sent in test mode).
     */
    public function sendPending(): int
    {
        $testMode = Setting::testMode();

        $pending = PreviousMonthChange::query()
            ->whereNull('sent_at')
            ->with(['person', 'project', 'editor'])
            ->orderBy('id')
            ->get();

        /** @var array<string, array{user: User, day: CarbonInterface, sections: list<array{person: User, project: Project, changes: list<PreviousMonthChange>}>}> $emails */
        $emails = [];

        $pending
            ->groupBy(fn (PreviousMonthChange $change) => "{$change->user_id}:{$change->project_id}:{$change->changed_on->toDateString()}")
            ->each(function (Collection $changes) use (&$emails) {
                /** @var PreviousMonthChange $first */
                $first = $changes->first();
                $day = $first->changed_on->toDateString();

                foreach ($this->recipients($first->project, $changes) as $recipientId => $rows) {
                    $key = "{$recipientId}:{$day}";

                    $emails[$key] ??= ['user' => $rows['user'], 'day' => $first->changed_on, 'sections' => []];
                    $emails[$key]['sections'][] = [
                        'person' => $first->person,
                        'project' => $first->project,
                        'changes' => $rows['changes']->values()->all(),
                    ];
                }
            });

        if (! $testMode) {
            foreach ($emails as $email) {
                $email['user']->notify(new PreviousMonthEdits($email['day'], $email['sections']));
            }
        }

        PreviousMonthChange::whereKey($pending->pluck('id'))->update(['sent_at' => now()]);

        return count($emails);
    }

    /**
     * Who gets the email, with the changes they should see: the project's managers, otherwise
     * the Admins, otherwise the Owner, always leaving out the changes a person made themselves.
     *
     * @param  Collection<int, PreviousMonthChange>  $changes
     * @return array<int, array{user: User, changes: Collection<int, PreviousMonthChange>}>
     */
    private function recipients(Project $project, Collection $changes): array
    {
        $tiers = [
            $project->managers()->get(),
            User::query()->where('role', UserRole::Admin)->orderBy('id')->get(),
            User::query()->where('role', UserRole::Owner)->orderBy('id')->get(),
        ];

        foreach ($tiers as $tier) {
            $recipients = [];

            foreach ($tier as $candidate) {
                $others = $changes->reject(fn (PreviousMonthChange $change) => $change->editor_id === $candidate->getKey());

                if ($others->isNotEmpty()) {
                    $recipients[$candidate->getKey()] = ['user' => $candidate, 'changes' => $others];
                }
            }

            if ($recipients !== []) {
                return $recipients;
            }
        }

        return [];
    }
}
