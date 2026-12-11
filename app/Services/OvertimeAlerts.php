<?php

namespace App\Services;

use App\Models\OutgoingEmail;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The email to the managers of a project when a person confirms overtime: a day above the
 * overtime limit. One email per manager and project is written to the outgoing emails right
 * away (the sender cron delivers it, and Test mode keeps it from being sent). The Internal
 * project has no managers and sends nothing, and the person is never told about themselves.
 */
class OvertimeAlerts
{
    /**
     * @param  Collection<int, TimeEntry>  $entries  The entries just added or changed on the day.
     * @return int The number of emails written.
     */
    public function notify(User $person, CarbonInterface $day, int $dayTotal, Collection $entries): int
    {
        $written = 0;

        $entries->each(fn (TimeEntry $entry) => $entry->loadMissing('project', 'activity'));

        $entries
            ->groupBy(fn (TimeEntry $entry) => $entry->project->parent_id ?? $entry->project_id)
            ->each(function (Collection $group) use ($person, $day, $dayTotal, &$written) {
                /** @var TimeEntry $first */
                $first = $group->first();
                $project = $first->project->parent_id === null ? $first->project : $first->project->parent()->withTrashed()->first();

                if ($project === null || $project->is_system) {
                    return;
                }

                $rows = $group->map(fn (TimeEntry $entry) => [
                    'project' => $entry->projectLabel(),
                    'activity' => $entry->activity->name,
                    'time' => $this->format($entry->duration_minutes),
                    'notes' => $entry->notes,
                ])->values()->all();

                foreach ($project->managers()->get()->reject(fn (User $manager) => $manager->is($person)) as $manager) {
                    OutgoingEmail::create([
                        'subject' => __('Overtime: :person on :day', ['person' => $person->name, 'day' => $day->format('j M Y')]),
                        'user_id' => $manager->getKey(),
                        'to_email' => [$manager->email],
                        'html_body' => view('emails.overtime', [
                            'name' => $manager->name,
                            'person' => $person->name,
                            'day' => $day->format('l j M Y'),
                            'project' => $project->name,
                            'total' => $this->format($dayTotal),
                            'rows' => $rows,
                        ])->render(),
                    ]);

                    $written++;
                }
            });

        return $written;
    }

    private function format(int $minutes): string
    {
        return sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60);
    }
}
