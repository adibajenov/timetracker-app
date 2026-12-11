<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Record who did what, with the values before and after. The person is the one the
     * action was done to or about, so that filtering by person finds it.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        ?User $actor,
        AuditAction $action,
        ?Model $subject,
        ?string $summary,
        ?array $before = null,
        ?array $after = null,
        ?User $person = null,
    ): AuditLog {
        return AuditLog::create([
            'actor_id' => $actor?->getKey(),
            'person_id' => $person?->getKey(),
            'action' => $action->value,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_summary' => $summary,
            'before' => $before,
            'after' => $after,
        ]);
    }
}
