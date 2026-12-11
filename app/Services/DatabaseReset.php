<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\Activity;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Wipes the demo and test data: every person except the Owner, every project except Internal
 * (and Internal's sub-projects), the activities that are not enabled on Internal, and all time,
 * approvals, change notices and history. Settings are left alone.
 */
class DatabaseReset
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @return array{people: int, projects: int, activities: int, entries: int}
     */
    public function reset(User $owner): array
    {
        $photos = [];

        $counts = DB::transaction(function () use ($owner, &$photos) {
            $internal = Project::internal();

            $entries = DB::table('time_entries')->count();

            DB::table('time_entries')->delete();
            DB::table('month_approvals')->delete();
            DB::table('long_day_reviews')->delete();
            DB::table('previous_month_changes')->delete();
            DB::table('audit_logs')->delete();

            $projects = Project::withTrashed()
                ->where('is_system', false)
                ->where(fn ($query) => $query->whereNull('parent_id')->orWhere('parent_id', '!=', $internal->getKey()));
            $projectCount = (clone $projects)->count();
            $projects->forceDelete();

            $enabledOnInternal = DB::table('activity_project')
                ->where('project_id', $internal->getKey())
                ->pluck('activity_id');
            $activities = Activity::query()
                ->where('is_system', false)
                ->whereNotIn('id', $enabledOnInternal);
            $activityCount = (clone $activities)->count();
            $activities->delete();

            $people = User::withTrashed()->whereKeyNot($owner->getKey());
            $photos = (clone $people)->whereNotNull('profile_photo_path')->pluck('profile_photo_path')->all();
            $peopleCount = (clone $people)->count();
            $people->forceDelete();

            DB::table('sessions')
                ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $owner->getKey()))
                ->delete();
            DB::table('jobs')->delete();
            DB::table('failed_jobs')->delete();
            DB::table('password_reset_tokens')->delete();

            $this->audit->record(
                $owner,
                AuditAction::DatabaseReset,
                null,
                sprintf('%d people, %d projects, %d activities and %d time entries removed', $peopleCount, $projectCount, $activityCount, $entries),
            );

            return ['people' => $peopleCount, 'projects' => $projectCount, 'activities' => $activityCount, 'entries' => $entries];
        });

        foreach ($photos as $path) {
            Storage::disk(User::PROFILE_PHOTO_DISK)->delete($path);
        }

        return $counts;
    }
}
