<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendTestEmailRequest;
use App\Notifications\TestEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Throwable;

class SettingsTestEmailController extends Controller
{
    /**
     * Send one test message to the given address and report whether it worked. Nothing is stored.
     */
    public function __invoke(SendTestEmailRequest $request): RedirectResponse
    {
        $email = $request->validated('email');

        try {
            Notification::route('mail', $email)->notifyNow(new TestEmail($request->user()));
        } catch (Throwable $exception) {
            report($exception);

            Inertia::flash('toast', ['type' => 'error', 'message' => __('The test email could not be sent. Check the mail settings in .env.')]);

            return to_route('settings.edit');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Test email sent to :email.', ['email' => $email])]);

        return to_route('settings.edit');
    }
}
