<?php

namespace App\Console\Commands;

use App\Services\PreviousMonthAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('time:send-previous-month-alerts')]
#[Description('Email the managers about changes made to the previous month today')]
class SendPreviousMonthAlerts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PreviousMonthAlerts $alerts): int
    {
        $this->info(sprintf('%d email(s) sent.', $alerts->sendPending()));

        return self::SUCCESS;
    }
}
