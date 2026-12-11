<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A change to someone's time in the previous month, waiting to be reported to the managers
 * of the project in the end-of-day email.
 *
 * @property int $id
 * @property int $user_id
 * @property int $project_id
 * @property int|null $editor_id
 * @property string $action
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property Carbon $changed_on
 * @property Carbon|null $sent_at
 */
#[Fillable(['user_id', 'project_id', 'editor_id', 'action', 'before', 'after', 'changed_on', 'sent_at'])]
class PreviousMonthChange extends Model
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const DELETED = 'deleted';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'changed_on' => 'date',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * The person whose time was changed.
     *
     * @return BelongsTo<User, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /**
     * The top-level project the change belongs to.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editor_id')->withTrashed();
    }
}
