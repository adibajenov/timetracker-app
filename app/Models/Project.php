<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property string $name
 * @property int|null $parent_id
 * @property bool $is_active
 * @property bool $is_system
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'is_active'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * The built-in project everyone is assigned to.
     */
    public static function internal(): self
    {
        return static::query()->where('is_system', true)->firstOrFail();
    }

    public function isSubProject(): bool
    {
        return $this->parent_id !== null;
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function subProjects(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    /**
     * Everyone assigned to the project, with the Manager flag on the assignment.
     *
     * @return BelongsToMany<User, $this>
     */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('is_manager')->withTimestamps();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function managers(): BelongsToMany
    {
        return $this->people()->wherePivot('is_manager', true);
    }

    /**
     * The activities enabled on this project, with the project's billing choice. Legal
     * Holiday is not stored here: it is always enabled (see `enabledActivities`).
     *
     * @return BelongsToMany<Activity, $this>
     */
    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class)->withPivot('is_billable')->withTimestamps();
    }

    /**
     * The activities time can be recorded against on this project: the system activity
     * (Legal Holiday, always on) plus the active ones the project has enabled.
     *
     * @return Builder<Activity>
     */
    public function enabledActivities(): Builder
    {
        $projectId = $this->isSubProject() ? $this->parent_id : $this->getKey();

        return Activity::query()->where(fn (Builder $query) => $query
            ->where('is_system', true)
            ->orWhere(fn (Builder $enabled) => $enabled
                ->where('is_active', true)
                ->whereIn('id', DB::table('activity_project')->where('project_id', $projectId)->select('activity_id'))));
    }

    /**
     * The projects a person can see on the Projects list: the Owner and Admins see all of
     * them, a manager sees the ones they manage, and everyone else the ones they are
     * assigned to. Sub-projects follow their parent.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasAdminAccess()) {
            return;
        }

        $query->whereHas('people', fn (Builder $people) => $people->whereKey($user->getKey()));
    }

    /**
     * Whether any time has ever been tracked on this project or its sub-projects. Permanent
     * delete is only offered when this is false.
     */
    public function hasTrackedTime(): bool
    {
        if (! Schema::hasTable('time_entries')) {
            return false;
        }

        $ids = $this->subProjects()->withTrashed()->pluck('id')->push($this->getKey());

        return DB::table('time_entries')->whereIn('project_id', $ids)->exists();
    }

    public function canBeDeletedPermanently(): bool
    {
        return ! $this->is_system && ! $this->hasTrackedTime();
    }
}
