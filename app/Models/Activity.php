<?php

namespace App\Models;

use App\Enums\Billability;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property string $name
 * @property Billability $default_billability
 * @property bool $is_active
 * @property bool $is_system
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'default_billability', 'is_active'])]
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_billability' => Billability::class,
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * The projects that have enabled this activity, with the project's billing choice.
     * Legal Holiday is not stored here because it is enabled on every project.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withPivot('is_billable')->withTimestamps();
    }

    /**
     * The activities a person sees on the Activities list. The Owner and Admins see the
     * whole catalogue; everyone else sees the active activities enabled on a project they
     * are assigned to, plus Legal Holiday, which is on every project.
     *
     * @param  Builder<Activity>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasAdminAccess()) {
            return;
        }

        $query->where('is_active', true)->where(fn (Builder $inner) => $inner
            ->where('is_system', true)
            ->orWhereHas('projects', fn (Builder $projects) => $projects
                ->whereHas('people', fn (Builder $people) => $people->whereKey($user->getKey()))));
    }

    /**
     * Whether any time has ever been tracked with this activity. Permanent delete is only
     * offered when this is false.
     */
    public function hasTrackedTime(): bool
    {
        return Schema::hasTable('time_entries')
            && DB::table('time_entries')->where('activity_id', $this->getKey())->exists();
    }

    /**
     * Whether this activity can be removed for good.
     */
    public function canBeDeletedPermanently(): bool
    {
        return ! $this->is_system && ! $this->hasTrackedTime();
    }
}
