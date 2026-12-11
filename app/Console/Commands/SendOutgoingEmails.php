<?php

namespace App\Console\Commands;

use App\Services\OutgoingEmailSender;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('time:send-outgoing-emails')]
#[Description('Send the emails waiting in the outgoing emails table')]
class SendOutgoingEmails extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(OutgoingEmailSender $sender): int
    {
        $this->info(sprintf('%d email(s) sent.', $sender->sendPending()));

        return self::SUCCESS;
    }
}
