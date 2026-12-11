<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\MonthApproval;
use App\Models\OutgoingEmail;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\ScheduledReports;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduledReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $ann;

    private User $bob;

    private User $cara;

    private User $owner;

    private Activity $activity;

    private Project $mine;

    protected function setUp(): void
    {
        parent::setUp();

        $joined = ['created_at' => '2026-01-01 09:00:00'];

        $this->owner = User::factory()->withRole(UserRole::Owner)->create(['name' => 'Olga Owner'] + $joined);
        $this->admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Alice Admin'] + $joined);
        $this->manager = User::factory()->create(['name' => 'Max Manager'] + $joined);
        $this->ann = User::factory()->create(['name' => 'Ann Active'] + $joined);
        $this->bob = User::factory()->create(['name' => 'Bob Busy'] + $joined);
        $this->cara = User::factory()->create(['name' => 'Cara Elsewhere'] + $joined);

        $this->mine = Project::factory()->withPeople([$this->ann, $this->bob], [$this->manager, $this->admin])->create(['name' => 'Mine']);
        Project::factory()->withPeople([$this->cara])->create(['name' => 'Other']);

        $this->activity = Activity::factory()->create();
    }

    private function log(User $user, string $date, int $hours): void
    {
        TimeEntry::factory()->create([
            'user_id' => $user->getKey(), 'project_id' => $this->mine->getKey(), 'activity_id' => $this->activity->getKey(),
            'date' => $date, 'duration_minutes' => $hours * 60,
        ]);
    }

    private function emailFor(User $user): ?OutgoingEmail
    {
        return OutgoingEmail::query()->where('user_id', $user->getKey())->first();
    }

    public function test_report_crons_are_scheduled_at_eight_on_mondays_and_the_second(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy->description;

        $this->assertSame('0 8 * * 1', $events['write-weekly-report-emails']->expression);
        $this->assertSame('0 8 2 * *', $events['write-monthly-report-emails']->expression);
    }

    public function test_weekly_report_lists_people_under_40_hours_per_recipient_scope(): void
    {
        $this->travelTo('2026-11-09 08:00:00');

        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $day) {
            $this->log($this->admin, $day, 8);
            $this->log($this->manager, $day, 8);
            $this->log($this->bob, $day, 8);
        }

        $this->log($this->ann, '2026-11-02', 20);
        $this->log($this->ann, '2026-11-09', 40);

        $this->assertSame(2, app(ScheduledReports::class)->writeEmails(ScheduledReports::WEEKLY));
        $this->assertSame(2, OutgoingEmail::count());

        $admin = $this->emailFor($this->admin);
        $this->assertSame('Weekly time report: 2 Nov – 8 Nov 2026', $admin->subject);
        $this->assertSame([$this->admin->email], $admin->to_email);
        $this->assertFalse($admin->sent);
        $this->assertStringContainsString('Ann Active', $admin->html_body);
        $this->assertStringContainsString('Cara Elsewhere', $admin->html_body);
        $this->assertStringNotContainsString('Bob Busy', $admin->html_body);
        $this->assertStringNotContainsString('Olga Owner', $admin->html_body);
        $this->assertStringContainsString('20.00', $admin->html_body);

        $manager = $this->emailFor($this->manager);
        $this->assertStringContainsString('Ann Active', $manager->html_body);
        $this->assertStringNotContainsString('Cara Elsewhere', $manager->html_body);

        $this->assertNull($this->emailFor($this->owner));
        $this->assertNull($this->emailFor($this->ann));
    }

    public function test_admins_are_left_out_of_the_reports_even_when_they_manage_a_project_but_still_get_them(): void
    {
        $plain = User::factory()->withRole(UserRole::Admin)->manager($this->mine)->create(['name' => 'Pat Part-time Admin', 'created_at' => '2026-01-01 09:00:00']);
        $this->travelTo('2026-11-09 08:00:00');

        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $day) {
            $this->log($this->admin, $day, 8);
            $this->log($this->manager, $day, 8);
            $this->log($this->bob, $day, 8);
        }

        $this->log($this->ann, '2026-11-02', 20);

        app(ScheduledReports::class)->writeEmails(ScheduledReports::WEEKLY);

        $this->travelTo('2026-12-02 08:00:00');
        app(ScheduledReports::class)->writeEmails(ScheduledReports::MONTHLY);

        $this->assertNotNull($this->emailFor($plain));

        foreach (OutgoingEmail::query()->get() as $email) {
            $expected = $email->user_id === $plain->getKey() ? 1 : 0;

            $this->assertSame($expected, substr_count($email->html_body, 'Pat Part-time Admin'), $email->subject);
        }
    }

    public function test_running_the_weekly_report_twice_writes_nothing_new(): void
    {
        $this->travelTo('2026-11-09 08:00:00');

        $reports = app(ScheduledReports::class);

        $this->assertSame(2, $reports->writeEmails(ScheduledReports::WEEKLY));
        $this->assertSame(0, $reports->writeEmails(ScheduledReports::WEEKLY));
        $this->assertSame(2, OutgoingEmail::count());
    }

    public function test_no_email_when_everyone_has_40_hours(): void
    {
        $this->travelTo('2026-11-09 08:00:00');

        foreach ([$this->admin, $this->manager, $this->ann, $this->bob, $this->cara] as $user) {
            foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $day) {
                $this->log($user, $day, 8);
            }
        }

        $this->assertSame(0, app(ScheduledReports::class)->writeEmails(ScheduledReports::WEEKLY));
    }

    public function test_people_who_joined_after_the_week_are_not_listed(): void
    {
        $this->travelTo('2026-11-09 08:00:00');

        User::factory()->create(['name' => 'Nina Newcomer', 'created_at' => '2026-11-09 07:00:00']);

        app(ScheduledReports::class)->writeEmails(ScheduledReports::WEEKLY);

        $this->assertStringNotContainsString('Nina Newcomer', $this->emailFor($this->admin)->html_body);
    }

    public function test_people_whose_account_is_newer_than_their_time_history_are_still_listed(): void
    {
        $this->travelTo('2026-11-09 08:00:00');

        $seeded = User::factory()->create(['name' => 'Sam Seeded', 'created_at' => '2026-11-06 09:00:00']);
        $this->log($seeded, '2026-10-05', 8);

        app(ScheduledReports::class)->writeEmails(ScheduledReports::WEEKLY);

        $this->assertStringContainsString('Sam Seeded', $this->emailFor($this->admin)->html_body);
    }

    public function test_monthly_report_lists_incomplete_and_unapproved_months(): void
    {
        $this->travelTo('2026-11-02 08:00:00');

        $weekdays = collect(range(1, 31))
            ->map(fn (int $day) => sprintf('2026-10-%02d', $day))
            ->filter(fn (string $date) => ! in_array(date('N', strtotime($date)), ['6', '7']))
            ->values();

        $this->assertCount(22, $weekdays);

        foreach ([$this->admin, $this->manager, $this->ann, $this->cara] as $user) {
            foreach ($weekdays as $day) {
                $this->log($user, $day, 8);
            }
        }

        foreach ($weekdays->take(10) as $day) {
            $this->log($this->bob, $day, 8);
        }

        foreach ([$this->admin, $this->manager, $this->cara] as $user) {
            MonthApproval::query()->forceCreate([
                'user_id' => $user->getKey(), 'month' => '2026-10-01', 'approved' => true,
                'approved_by' => $this->admin->getKey(), 'approved_at' => now(),
            ]);
        }

        $this->assertSame(2, app(ScheduledReports::class)->writeEmails(ScheduledReports::MONTHLY));

        $admin = $this->emailFor($this->admin);
        $this->assertSame('Monthly time report: October 2026', $admin->subject);
        $this->assertStringContainsString('Time not completed', $admin->html_body);
        $this->assertStringContainsString('Month waiting for approval', $admin->html_body);
        $this->assertSame(2, substr_count($admin->html_body, 'Bob Busy'));
        $this->assertSame(1, substr_count($admin->html_body, 'Ann Active'));
        $this->assertStringContainsString('176.00', $admin->html_body);
        $this->assertStringNotContainsString('Cara Elsewhere', $admin->html_body);
        $this->assertStringNotContainsString('Max Manager', $admin->html_body);

        $this->assertSame(0, app(ScheduledReports::class)->writeEmails(ScheduledReports::MONTHLY));
    }
}
