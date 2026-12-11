<?php

namespace App\Services;

use App\Models\OutgoingEmail;
use App\Models\Setting;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the emails waiting in outgoing_emails. In test mode nothing is sent and the emails
 * are only marked as sent. A failed attempt adds one to error_count and keeps the reason in
 * error_details; an email that has failed MAX_ERRORS times is left alone.
 */
class OutgoingEmailSender
{
    public const MAX_ERRORS = 3;

    public const BATCH = 50;

    /**
     * Send the pending emails and return how many were sent (or marked as sent in test mode).
     */
    public function sendPending(): int
    {
        $testMode = Setting::testMode();
        $sent = 0;

        $pending = OutgoingEmail::query()
            ->where('sent', false)
            ->where('error_count', '<', self::MAX_ERRORS)
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        foreach ($pending as $email) {
            if ($testMode) {
                $email->update(['sent' => true]);
                $sent++;

                continue;
            }

            try {
                Mail::html($email->html_body, function (Message $message) use ($email) {
                    $message->to($email->to_email)->subject($email->subject);

                    if ($email->cc) {
                        $message->cc($email->cc);
                    }

                    if ($email->bcc) {
                        $message->bcc($email->bcc);
                    }
                });

                $email->update(['sent' => true]);
                $sent++;
            } catch (Throwable $exception) {
                $email->update([
                    'error_count' => $email->error_count + 1,
                    'error_details' => $exception::class.': '.$exception->getMessage(),
                ]);
            }
        }

        return $sent;
    }
}
