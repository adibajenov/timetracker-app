<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Housekeeping numbers for the Admin's Dashboard: gaps in the setup, new people, the health of
 * the email queue and the latest administration. Business figures come from CompanyOverview.
 */
class AdminOverview
{
    /**
     * Days without time after which an active project is suggested for deactivating, and how far
     * back "new people" and "edits to ended months" look.
     */
    public const QUIET_DAYS = 30;

    public const LISTED = 5;

    /**
     * A queued email older than this many minutes suggests the queue worker is not running.
     */
    public const STALE_QUEUE_MINUTES = 15;

    /**
     * @return array<string, mixed>
     */
    public function for(): array
    {
        $since = now()->subDays(self::QUIET_DAYS)->startOfDay()->toImmutable();

        return [
            'setupGaps' => $this->setupGaps($since),
            'newPeople' => $this->list(User::query()->where('role', '!=', UserRole::Owner->value)->where('created_at', '>=', $since)->orderBy('name')),
            'editedEndedMonths' => DB::table('previous_month_changes')->where('created_at', '>=', $since)->count(),
            'system' => $this->system(),
            'quietDays' => self::QUIET_DAYS,
        ];
    }

    /**
     * @return array<string, array{count: int, items: list<array{id: int, name: string}>}>
     */
    private function setupGaps(CarbonImmutable $since): array
    {
        $activeProjects = fn (): Builder => Project::query()->whereNull('parent_id')->where('is_system', false)->where('is_active', true);

        return [
            'projectsWithoutManager' => $this->list($activeProjects()->whereDoesntHave('managers')->orderBy('name')),
            'projectsWithoutPeople' => $this->list($activeProjects()->whereDoesntHave('people')->orderBy('name')),
            'peopleWithoutProject' => $this->list(
                User::query()->where('role', '!=', UserRole::Owner->value)
                    ->whereDoesntHave('projects', fn (Builder $projects) => $projects->where('is_system', false))
                    ->orderBy('name'),
            ),
            'quietProjects' => $this->list(
                $activeProjects()
                    ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                        ->from('time_entries as entry')
                        ->join('projects as used', 'used.id', '=', 'entry.project_id')
                        ->whereColumn(DB::raw('coalesce(used.parent_id, used.id)'), 'projects.id')
                        ->where('entry.date', '>=', $since->toDateString()))
                    ->orderBy('name'),
            ),
            'unusedActivities' => $this->list(
                Activity::query()->where('is_system', false)->where('is_active', true)
                    ->whereDoesntHave('projects')
                    ->orderBy('name'),
            ),
        ];
    }

    /**
     * The total and the first few names of a query.
     *
     * @param  Builder<*>  $query
     * @return array{count: int, items: list<array{id: int, name: string}>}
     */
    private function list(Builder $query): array
    {
        return [
            'count' => (clone $query)->count(),
            'items' => (clone $query)->limit(self::LISTED)->get(['id', 'name'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'name' => (string) $row->name])
                ->all(),
        ];
    }

    /**
     * @return array{pendingJobs: int, oldestJobMinutes: int|null, failedJobs: int, queueWarning: bool, testMode: bool}
     */
    private function system(): array
    {
        $oldest = DB::table('jobs')->min('created_at');
        $oldestMinutes = $oldest === null ? null : (int) floor((now()->timestamp - (int) $oldest) / 60);
        $failed = DB::table('failed_jobs')->count();

        return [
            'pendingJobs' => DB::table('jobs')->count(),
            'oldestJobMinutes' => $oldestMinutes,
            'failedJobs' => $failed,
            'queueWarning' => $failed > 0 || ($oldestMinutes !== null && $oldestMinutes > self::STALE_QUEUE_MINUTES),
            'testMode' => Setting::testMode(),
        ];
    }
}
