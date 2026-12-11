<?php

namespace Tests\Feature;

use App\Models\OutgoingEmail;
use App\Models\Setting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class OutgoingEmailSenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_emails_are_sent_and_marked(): void
    {
        Setting::put(Setting::TEST_MODE, '0');
        Mail::shouldReceive('html')->once();

        $email = OutgoingEmail::factory()->create(['cc' => ['cc@example.com'], 'bcc' => ['bcc@example.com']]);

        $this->artisan('time:send-outgoing-emails')->expectsOutput('1 email(s) sent.')->assertSuccessful();

        $this->assertTrue($email->fresh()->sent);
        $this->assertSame(0, $email->fresh()->error_count);
    }

    public function test_test_mode_marks_emails_sent_without_sending(): void
    {
        Setting::put(Setting::TEST_MODE, '1');
        Mail::shouldReceive('html')->never();

        $email = OutgoingEmail::factory()->create();

        $this->artisan('time:send-outgoing-emails')->assertSuccessful();

        $this->assertTrue($email->fresh()->sent);
    }

    public function test_a_failure_is_counted_and_its_reason_is_stored(): void
    {
        Setting::put(Setting::TEST_MODE, '0');
        Mail::shouldReceive('html')->andThrow(new RuntimeException('SMTP is down'));

        $email = OutgoingEmail::factory()->create();

        $this->artisan('time:send-outgoing-emails')->expectsOutput('0 email(s) sent.')->assertSuccessful();

        $email->refresh();
        $this->assertFalse($email->sent);
        $this->assertSame(1, $email->error_count);
        $this->assertSame('RuntimeException: SMTP is down', $email->error_details);
    }

    public function test_emails_that_failed_three_times_are_ignored_and_others_are_retried(): void
    {
        Setting::put(Setting::TEST_MODE, '0');
        Mail::shouldReceive('html')->once();

        $stuck = OutgoingEmail::factory()->create(['error_count' => 3, 'error_details' => 'old']);
        $retry = OutgoingEmail::factory()->create(['error_count' => 2]);
        $done = OutgoingEmail::factory()->sent()->create();

        $this->artisan('time:send-outgoing-emails')->expectsOutput('1 email(s) sent.')->assertSuccessful();

        $this->assertFalse($stuck->fresh()->sent);
        $this->assertSame(3, $stuck->fresh()->error_count);
        $this->assertTrue($retry->fresh()->sent);
        $this->assertTrue($done->fresh()->sent);
    }

    public function test_the_sender_is_scheduled_every_five_minutes(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'time:send-outgoing-emails'));

        $this->assertSame('*/5 * * * *', $events->first()->expression);
    }
}
