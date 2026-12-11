<?php

namespace App\Models;

use Database\Factories\OutgoingEmailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An email waiting in the database to be sent by a separate cron. Failed attempts raise
 * error_count and keep the reason in error_details; sent mails stay as a record.
 *
 * @property int $id
 * @property string $subject
 * @property int|null $user_id
 * @property list<string> $to_email
 * @property list<string>|null $cc
 * @property list<string>|null $bcc
 * @property string $html_body
 * @property bool $sent
 * @property int $error_count
 * @property string|null $error_details
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['subject', 'user_id', 'to_email', 'cc', 'bcc', 'html_body', 'sent', 'error_count', 'error_details'])]
class OutgoingEmail extends Model
{
    /** @use HasFactory<OutgoingEmailFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'to_email' => 'array',
            'cc' => 'array',
            'bcc' => 'array',
            'sent' => 'boolean',
            'error_count' => 'integer',
        ];
    }

    /**
     * The person the email is addressed to.
     *
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
