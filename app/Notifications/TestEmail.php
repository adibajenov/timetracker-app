<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A test message an Owner or Admin sends from Settings to check that email delivery works.
 */
class TestEmail extends Notification
{
    public function __construct(public User $sender) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Test email from :app', ['app' => config('app.name')]))
            ->greeting(__('It works!'))
            ->line(__('This is a test message from :app. If you can read it, email delivery is set up correctly.', ['app' => config('app.name')]))
            ->line(__('Sent by :name on :date.', ['name' => $this->sender->name, 'date' => now()->format('j M Y, H:i')]));
    }
}
