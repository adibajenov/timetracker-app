<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property UserRole $role
 * @property string|null $profile_photo_path
 * @property Carbon|null $deleted_at
 * @property-read string|null $profile_photo_url
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The disk that holds profile pictures.
     */
    public const PROFILE_PHOTO_DISK = 'public';

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = ['profile_photo_url'];

    /**
     * Owner and Admins can see and change everyone's data and the global settings.
     */
    public function hasAdminAccess(): bool
    {
        return in_array($this->role, [UserRole::Owner, UserRole::Admin], true);
    }

    /**
     * Everyone is assigned to the built-in Internal project from the start.
     */
    protected static function booted(): void
    {
        static::created(function (User $user) {
            Project::query()->where('is_system', true)->each(
                fn (Project $project) => $project->people()->syncWithoutDetaching([$user->getKey() => ['is_manager' => false]]),
            );
        });
    }

    /**
     * The projects the person is assigned to, with the Manager flag on each assignment.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withPivot('is_manager')->withTimestamps();
    }

    /**
     * The projects the person manages.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function managedProjects(): BelongsToMany
    {
        return $this->projects()->wherePivot('is_manager', true);
    }

    /**
     * The people who are expected to log time: everyone except the Owner and the Admins, who
     * are not required to have any hours (managers are users with a manager flag, so they are
     * expected to). They are the ones listed when time is missing, included in the weekly and
     * monthly reports and the only ones whose month gets approved.
     *
     * @param  Builder<User>  $query
     */
    public function scopeExpectedToTrackTime(Builder $query): void
    {
        $query->where('role', UserRole::User->value);
    }

    /**
     * Whether the person is expected to log time (see scopeExpectedToTrackTime).
     */
    public function isExpectedToTrackTime(): bool
    {
        return $this->role === UserRole::User;
    }

    /**
     * The people whose month the given person may approve: everyone expected to log time for
     * the Owner and Admins; for a manager the people on the projects they manage, plus
     * themselves. The Owner and Admins do not need approval, so they are never in the list.
     *
     * @param  Builder<User>  $query
     */
    public function scopeApprovableBy(Builder $query, User $actor): void
    {
        $query->expectedToTrackTime();

        if ($actor->hasAdminAccess()) {
            return;
        }

        $query->where(fn (Builder $inner) => $inner
            ->whereKey($actor->getKey())
            ->orWhereHas('projects', fn (Builder $projects) => $projects->whereIn('projects.id', $actor->managedProjects()->select('projects.id'))));
    }

    /**
     * Whether any time has ever been logged for this person. Permanent delete is only
     * offered when this is false.
     */
    public function hasTrackedTime(): bool
    {
        return Schema::hasTable('time_entries')
            && DB::table('time_entries')->where('user_id', $this->getKey())->exists();
    }

    /**
     * Whether the person can be removed for good.
     */
    public function canBeDeletedPermanently(): bool
    {
        return $this->role !== UserRole::Owner && ! $this->hasTrackedTime();
    }

    /**
     * Whether the person manages the given project (a sub-project follows its parent).
     */
    public function isManagerOf(Project $project): bool
    {
        $projectId = $project->parent_id ?? $project->getKey();

        return $this->managedProjects()->whereKey($projectId)->exists();
    }

    /**
     * A person is "a Manager" in the menus and emails when they manage at least one project.
     */
    public function managesAnyProject(): bool
    {
        return $this->managedProjects()->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    /**
     * Get the public URL of the profile picture, or null when none is set.
     *
     * @return Attribute<string|null, never>
     */
    protected function profilePhotoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->profile_photo_path
            ? Storage::disk(self::PROFILE_PHOTO_DISK)->url($this->profile_photo_path)
            : null);
    }

    /**
     * Replace the profile picture and remove the previous file.
     */
    public function updateProfilePhoto(UploadedFile $photo): void
    {
        $previousPath = $this->profile_photo_path;

        $this->forceFill([
            'profile_photo_path' => $photo->store('profile-photos', self::PROFILE_PHOTO_DISK),
        ])->save();

        if ($previousPath) {
            Storage::disk(self::PROFILE_PHOTO_DISK)->delete($previousPath);
        }
    }

    /**
     * Remove the profile picture and its file.
     */
    public function deleteProfilePhoto(): void
    {
        if (! $this->profile_photo_path) {
            return;
        }

        Storage::disk(self::PROFILE_PHOTO_DISK)->delete($this->profile_photo_path);

        $this->forceFill(['profile_photo_path' => null])->save();
    }
}
