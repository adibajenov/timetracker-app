<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\Billability;
use App\Models\Activity;
use App\Models\PreviousMonthChange;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\MonthWindow;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes and deletes time entries, enforcing the rules of the Timesheet and writing
 * every change to the audit log.
 */
class TimeEntryService
{
    public const MAX_DAY_MINUTES = 1440;

    /**
     * A day above this many minutes (8 hours) is overtime: the person is asked to confirm it
     * and the managers of the project are emailed.
     */
    public const OVERTIME_MINUTES = 480;

    public function __construct(private AuditLogger $audit, private PreviousMonthAlerts $alerts, private OvertimeAlerts $overtime) {}

    /**
     * Create an entry, or change `$entry` when given. Throws a ValidationException that names
     * the field when a rule is broken.
     *
     * When `$askOvertime` is true (a person entering their own time), an entry that takes the
     * day above the overtime limit is refused with an `overtime` error unless
     * `$overtimeConfirmed` is true; a confirmed one emails the project's managers.
     *
     * @param  array{date: string, project_id: int, sub_project_id?: int|null, activity_id: int, hours: int, minutes: int, notes?: string|null}  $data
     */
    public function save(User $actor, User $person, array $data, ?TimeEntry $entry = null, bool $askOvertime = false, bool $overtimeConfirmed = false): TimeEntry
    {
        $date = CarbonImmutable::parse($data['date'])->startOfDay();
        $minutes = $data['hours'] * 60 + $data['minutes'];

        if ($entry !== null && ($problem = MonthWindow::problem($person, $entry->date)) !== null) {
            $this->fail('date', $problem);
        }

        if (($problem = MonthWindow::problem($person, $date)) !== null) {
            $this->fail('date', $problem);
        }

        [$project, $lowest] = $this->resolveProject($person, $data, $entry);

        $activity = $this->resolveActivity($project, $lowest, (int) $data['activity_id'], $entry);

        if ($minutes <= 0) {
            $this->fail('hours', __('Enter a time greater than zero.'));
        }

        $others = TimeEntry::query()
            ->where('user_id', $person->getKey())
            ->whereDate('date', $date)
            ->when($entry, fn ($query) => $query->whereKeyNot($entry->getKey()))
            ->sum('duration_minutes');

        if ($others + $minutes > self::MAX_DAY_MINUTES) {
            $this->fail('hours', __('A day cannot add up to more than 24 hours (:logged already logged on this day).', ['logged' => $this->format((int) $others)]));
        }

        $overtimeTotal = $askOvertime ? $this->overtimeAfterSaving($person, $date, $minutes, $entry) : null;

        if ($overtimeTotal !== null && ! $overtimeConfirmed) {
            $this->fail('overtime', __('You have overtime: this day would add up to :total. Please confirm it to save.', ['total' => $this->format($overtimeTotal)]));
        }

        $values = [
            'project_id' => $lowest->getKey(),
            'activity_id' => $activity->getKey(),
            'date' => $date->toDateString(),
            'duration_minutes' => $minutes,
            'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
            'billable' => $this->isBillable($project, $activity),
            'updated_by' => $actor->getKey(),
        ];

        $saved = DB::transaction(function () use ($actor, $person, $entry, $values) {
            if ($entry === null) {
                $entry = TimeEntry::create($values + ['user_id' => $person->getKey(), 'created_by' => $actor->getKey()]);

                $this->record($actor, AuditAction::TimeEntryCreated, $entry, null, $after = $this->snapshot($entry));
                $this->alerts->record($actor, $entry, PreviousMonthChange::CREATED, null, $after);

                return $entry;
            }

            $before = $this->snapshot($entry);

            $entry->update($values);

            if ($before !== ($after = $this->snapshot($entry->refresh()))) {
                $this->record($actor, AuditAction::TimeEntryUpdated, $entry, $before, $after);
                $this->alerts->record($actor, $entry, PreviousMonthChange::UPDATED, $before, $after);
            }

            return $entry;
        });

        if ($overtimeTotal !== null) {
            $this->overtime->notify($person, $date, $overtimeTotal, collect([$saved]));
        }

        return $saved;
    }

    /**
     * The day's total after saving `$minutes` on `$date` (replacing `$entry` when given), when
     * that total is above the overtime limit and higher than it is now; otherwise null.
     */
    public function overtimeAfterSaving(User $person, CarbonInterface $date, int $minutes, ?TimeEntry $entry = null): ?int
    {
        $before = $this->dayTotal($person, $date);
        $replaced = $entry !== null && $entry->date->isSameDay($date) ? $entry->duration_minutes : 0;
        $after = $before - $replaced + $minutes;

        return $after > self::OVERTIME_MINUTES && $after > $before ? $after : null;
    }

    /**
     * Delete an entry unless its month is locked or approved.
     */
    public function delete(User $actor, TimeEntry $entry): void
    {
        if (($problem = MonthWindow::problem($entry->user, $entry->date)) !== null) {
            $this->fail('entry', $problem);
        }

        $before = $this->snapshot($entry);

        DB::transaction(function () use ($actor, $entry, $before) {
            $this->record($actor, AuditAction::TimeEntryDeleted, $entry, $before, null);
            $this->alerts->record($actor, $entry, PreviousMonthChange::DELETED, $before, null);

            $entry->delete();
        });
    }

    /**
     * The total minutes a person has logged on a day.
     */
    public function dayTotal(User $person, CarbonInterface $date): int
    {
        return (int) TimeEntry::query()
            ->where('user_id', $person->getKey())
            ->whereDate('date', $date)
            ->sum('duration_minutes');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: Project, 1: Project} The top-level project and the lowest level chosen.
     */
    private function resolveProject(User $person, array $data, ?TimeEntry $entry): array
    {
        $project = Project::query()->whereNull('parent_id')->find($data['project_id']);

        if ($project === null || ! $person->projects()->whereKey($project->getKey())->exists()) {
            $this->fail('project_id', __('Choose one of your projects.'));
        }

        $lowest = $project;

        if (filled($data['sub_project_id'] ?? null)) {
            $lowest = $project->subProjects()->find($data['sub_project_id'])
                ?? $this->fail('sub_project_id', __('Choose a sub-project of this project.'));
        }

        $unchanged = $entry !== null && $entry->project_id === $lowest->getKey();

        if (! $unchanged) {
            if (! $project->is_active) {
                $this->fail('project_id', __('This project is inactive and accepts no new time.'));
            }

            if (! $lowest->is_active) {
                $this->fail('sub_project_id', __('This sub-project is inactive and accepts no new time.'));
            }
        }

        return [$project, $lowest];
    }

    private function resolveActivity(Project $project, Project $lowest, int $activityId, ?TimeEntry $entry): Activity
    {
        $unchanged = $entry !== null && $entry->project_id === $lowest->getKey() && $entry->activity_id === $activityId;

        $query = $unchanged ? Activity::query() : $project->enabledActivities();

        return $query->find($activityId)
            ?? $this->fail('activity_id', __('Choose an activity that is enabled on this project.'));
    }

    /**
     * Non-billable activities (including Legal Holiday) are never billable; for the others the
     * project's choice decides, billable by default.
     */
    private function isBillable(Project $project, Activity $activity): bool
    {
        if ($activity->is_system || $activity->default_billability === Billability::NonBillable) {
            return false;
        }

        $override = $project->activities()->whereKey($activity->getKey())->first()?->pivot->is_billable;

        return $override === null ? true : (bool) $override;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(TimeEntry $entry): array
    {
        $entry->loadMissing(['project.parent', 'activity']);

        return [
            'date' => $entry->date->toDateString(),
            'project' => $entry->projectLabel(),
            'activity' => $entry->activity->name,
            'minutes' => $entry->duration_minutes,
            'billable' => $entry->billable,
            'notes' => $entry->notes,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function record(User $actor, AuditAction $action, TimeEntry $entry, ?array $before, ?array $after): void
    {
        $snapshot = $after ?? $before;

        $this->audit->record(
            $actor,
            $action,
            $entry,
            sprintf('%s · %s · %s · %s', $entry->user->name, CarbonImmutable::parse($snapshot['date'])->format('j M Y'), $snapshot['project'], $snapshot['activity']),
            $before,
            $after,
            $entry->user,
        );
    }

    private function format(int $minutes): string
    {
        return sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
