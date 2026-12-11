<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PersonInvitation;
use Illuminate\Support\Facades\URL;

/**
 * Invitation links: a signed link to the page where a person sets their password. It is
 * valid for 7 days and stops working as soon as the person's password changes, so it can
 * only be used once.
 */
class PersonInvitations
{
    public function url(User $person): string
    {
        return URL::temporarySignedRoute(
            'invitation.show',
            now()->addDays(PersonInvitation::VALID_DAYS),
            ['user' => $person->getKey(), 'v' => $this->version($person)],
        );
    }

    public function send(User $person): void
    {
        $person->notify(new PersonInvitation($this->url($person)));
    }

    /**
     * Whether the link's version still matches the person's current password.
     */
    public function isCurrent(User $person, ?string $version): bool
    {
        return $version !== null && hash_equals($this->version($person), $version);
    }

    private function version(User $person): string
    {
        return substr(hash_hmac('sha256', $person->password, (string) config('app.key')), 0, 16);
    }
}
