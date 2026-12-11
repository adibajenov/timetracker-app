<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email that lets a new person set their first password. The link stays valid for 7 days.
 */
class PersonInvitation extends Notification
{
    public const VALID_DAYS = 7;

    public function __construct(public string $url) {}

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
            ->subject(__('Your :app account', ['app' => config('app.name')]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('An account has been created for you on :app. Use the button below to choose your password.', ['app' => config('app.name')]))
            ->action(__('Set your password'), $this->url)
            ->line(__('This link is valid for :days days. If it expires, use "Forgot password" on the login page.', ['days' => self::VALID_DAYS]));
    }
}
