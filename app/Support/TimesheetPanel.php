<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TimeEntryService;
use Carbon\CarbonImmutable;

/**
 * What the entry form and the daily log need for one person on one day. It is shared by the
 * Timesheet and by the quick-add widget on the Dashboard.
 */
class TimesheetPanel
{
    /**
     * @return array<string, mixed>
     */
    public function props(User $person, CarbonImmutable $date): array
    {
        $entries = TimeEntry::query()
            ->where('user_id', $person->getKey())
            ->whereDate('date', $date)
            ->with(['project.parent', 'activity'])
            ->orderBy('id')
            ->get();

        $dayTotal = (int) $entries->sum('duration_minutes');
        $threshold = Setting::highDailyHoursThreshold();

        return [
            'date' => $date->toDateString(),
            'today' => now()->toDateString(),
            'dateRange' => [
                'min' => MonthWindow::earliest()->toDateString(),
                'max' => MonthWindow::latest()->toDateString(),
            ],
            'month' => [
                'status' => MonthWindow::status($person, $date),
                'problem' => MonthWindow::problem($person, $date),
                'isPreviousMonth' => $date->isSameMonth(now()->subMonthNoOverflow()),
            ],
            'entries' => $entries->map(fn (TimeEntry $entry) => [
                'id' => $entry->getKey(),
                'date' => $entry->date->toDateString(),
                'projectId' => $entry->project->parent_id ?? $entry->project_id,
                'subProjectId' => $entry->project->parent_id !== null ? $entry->project_id : null,
                'projectLabel' => $entry->projectLabel(),
                'activityId' => $entry->activity_id,
                'activityName' => $entry->activity->name,
                'minutes' => $entry->duration_minutes,
                'notes' => $entry->notes,
                'billable' => $entry->billable,
            ])->all(),
            'dayTotal' => $dayTotal,
            'highDailyHours' => $threshold,
            'overtimeMinutes' => TimeEntryService::OVERTIME_MINUTES,
            'aboveLimit' => $dayTotal > $threshold * 60,
            'projects' => $this->projectOptions($person),
        ];
    }

    /**
     * The projects the person can record time on, each with its sub-projects and activities.
     *
     * @return list<array<string, mixed>>
     */
    private function projectOptions(User $person): array
    {
        return $person->projects()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderByDesc('is_system')->orderBy('name')
            ->with(['subProjects' => fn ($subs) => $subs->where('is_active', true)])
            ->get()
            ->map(fn (Project $project) => [
                'id' => $project->getKey(),
                'name' => $project->name,
                'subProjects' => $project->subProjects->map(fn (Project $sub) => ['id' => $sub->getKey(), 'name' => $sub->name])->all(),
                'activities' => $project->enabledActivities()->orderByDesc('is_system')->orderBy('name')->get()->map(fn (Activity $activity) => [
                    'id' => $activity->getKey(),
                    'name' => $activity->name,
                    'isSystem' => $activity->is_system,
                    'billable' => $this->billable($project, $activity),
                ])->all(),
            ])->all();
    }

    private function billable(Project $project, Activity $activity): bool
    {
        if ($activity->is_system || $activity->default_billability->value === 'non_billable') {
            return false;
        }

        $override = $project->activities()->whereKey($activity->getKey())->first()?->pivot->is_billable;

        return $override === null ? true : (bool) $override;
    }
}
