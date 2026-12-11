<?php

use App\Services\ScheduledReports;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('time:send-previous-month-alerts')->dailyAt('23:55');

Schedule::call(fn () => app(ScheduledReports::class)->writeEmails(ScheduledReports::WEEKLY))
    ->name('write-weekly-report-emails')
    ->weeklyOn(1, '08:00')
    ->withoutOverlapping();

Schedule::call(fn () => app(ScheduledReports::class)->writeEmails(ScheduledReports::MONTHLY))
    ->name('write-monthly-report-emails')
    ->monthlyOn(2, '08:00')
    ->withoutOverlapping();

Schedule::command('time:send-outgoing-emails')->everyFiveMinutes()->withoutOverlapping();
