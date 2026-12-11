<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\LongDayReview;
use App\Models\OutgoingEmail;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LongDaysTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private User $manager;

    private User $ann;

    private User $bob;

    private User $cara;

    private Project $mine;

    private Project $other;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->owner = User::factory()->withRole(UserRole::Owner)->create();
        $this->admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Alice Admin']);
        $this->manager = User::factory()->create(['name' => 'Jane Manager']);
        $this->ann = User::factory()->create(['name' => 'Ann Active']);
        $this->bob = User::factory()->create(['name' => 'Bob Busy']);
        $this->cara = User::factory()->create(['name' => 'Cara Elsewhere']);

        $this->mine = Project::factory()->withPeople([$this->ann, $this->bob], [$this->manager])->create(['name' => 'Mine']);
        $this->other = Project::factory()->withPeople([$this->cara, $this->ann])->create(['name' => 'Other']);
        $this->activity = Activity::factory()->create(['name' => 'Development']);
    }

    private function log(User $user, string $date, int $minutes, ?Project $project = null): void
    {
        TimeEntry::factory()->create([
            'user_id' => $user->getKey(), 'project_id' => ($project ?? $this->mine)->getKey(), 'activity_id' => $this->activity->getKey(),
            'date' => $date, 'duration_minutes' => $minutes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function days(User $actor, array $query = []): array
    {
        return $this->actingAs($actor)->get(route('long-days.index', $query))->viewData('page')['props']['days'];
    }

    private function openCount(): int
    {
        return $this->actingAs($this->owner)->get(route('dashboard', ['month' => '2026-10']))
            ->viewData('page')['props']['overview']['attention']['daysOverLimit'];
    }

    public function test_days_above_eight_hours_are_listed_with_their_entries_and_exactly_eight_is_not()
    {
        $this->log($this->ann, '2026-10-05', 300);
        $this->log($this->ann, '2026-10-05', 240, $this->other);
        $this->log($this->bob, '2026-10-06', 480);
        $this->log($this->cara, '2026-10-07', 600, $this->other);

        $days = $this->days($this->admin);

        $this->assertSame(['Cara Elsewhere', 'Ann Active'], array_column($days, 'name'));
        $this->assertSame(['2026-10-07', '2026-10-05'], array_column($days, 'date'));
        $this->assertSame(540, $days[1]['minutes']);
        $this->assertCount(2, $days[1]['entries']);
        $this->assertSame(0, $days[1]['otherMinutes']);
        $this->assertFalse($days[1]['reviewed']);
    }

    public function test_admins_and_the_owner_are_left_out_and_so_are_other_months()
    {
        $this->log($this->admin, '2026-10-05', 700);
        $this->log($this->ann, '2026-09-10', 600);

        $this->assertSame([], $this->days($this->admin));
        $this->assertSame([['Ann Active', '2026-09-10']], collect($this->days($this->admin, ['month' => '2026-09']))->map(fn ($day) => [$day['name'], $day['date']])->all());

        $this->actingAs($this->admin)->get(route('long-days.index', ['month' => '2026-11']))->assertSessionHasErrors('month');
    }

    public function test_a_manager_sees_only_their_people_and_only_the_entries_on_their_projects()
    {
        $this->log($this->ann, '2026-10-05', 300);
        $this->log($this->ann, '2026-10-05', 240, $this->other);
        $this->log($this->cara, '2026-10-07', 600, $this->other);

        $days = $this->days($this->manager);

        $this->assertSame(['Ann Active'], array_column($days, 'name'));
        $this->assertSame(540, $days[0]['minutes']);
        $this->assertCount(1, $days[0]['entries']);
        $this->assertSame(240, $days[0]['otherMinutes']);

        $this->actingAs($this->manager)->get(route('long-days.index'))->assertInertia(fn (Assert $page) => $page->where('canOpenTimesheet', false)->where('limitHours', 8));
    }

    public function test_users_are_kept_out_and_guests_are_sent_to_login()
    {
        $this->actingAs($this->ann)->get(route('long-days.index'))->assertForbidden();

        auth()->logout();
        $this->get(route('long-days.index'))->assertRedirect(route('login'));
    }

    public function test_marking_a_day_as_ok_removes_it_from_the_dashboard_count_until_its_total_changes()
    {
        $this->log($this->ann, '2026-10-05', 540);
        $this->log($this->cara, '2026-10-07', 600, $this->other);

        $this->assertSame(2, $this->openCount());

        $this->actingAs($this->admin)->post(route('long-days.review', [$this->ann, '2026-10-05']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $review = LongDayReview::sole();
        $this->assertSame(540, $review->minutes);
        $this->assertSame($this->admin->getKey(), $review->reviewed_by);
        $this->assertSame(1, $this->openCount());

        $day = collect($this->days($this->admin))->firstWhere('name', 'Ann Active');
        $this->assertTrue($day['reviewed']);
        $this->assertSame('Alice Admin', $day['reviewedBy']);

        $this->log($this->ann, '2026-10-05', 30);
        $this->assertSame(2, $this->openCount());
        $this->assertFalse(collect($this->days($this->admin))->firstWhere('name', 'Ann Active')['reviewed']);

        $this->actingAs($this->admin)->post(route('long-days.review', [$this->ann, '2026-10-05']));
        $this->assertSame(1, LongDayReview::count());
        $this->assertSame(570, LongDayReview::sole()->minutes);

        $this->actingAs($this->admin)->delete(route('long-days.unreview', [$this->ann, '2026-10-05']));
        $this->assertSame(0, LongDayReview::count());
        $this->assertSame(2, $this->openCount());
    }

    public function test_the_manager_dashboard_counts_open_long_days_on_their_people()
    {
        $this->log($this->ann, '2026-10-05', 540);
        $this->log($this->cara, '2026-10-07', 600, $this->other);

        $count = fn () => $this->actingAs($this->manager)->get(route('dashboard', ['tab' => 'my-projects', 'month' => '2026-10']))
            ->viewData('page')['props']['manager']['attention']['longDays'];

        $this->assertSame(1, $count());

        $this->actingAs($this->manager)->post(route('long-days.review', [$this->ann, '2026-10-05']));

        $this->assertSame(0, $count());
    }

    public function test_asking_to_check_writes_one_email_per_person_and_day()
    {
        $this->log($this->ann, '2026-10-05', 540);

        $this->actingAs($this->admin)->post(route('long-days.check', [$this->ann, '2026-10-05']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $email = OutgoingEmail::sole();

        $this->assertSame('Please check your time on Mon 5 Oct 2026', $email->subject);
        $this->assertSame([$this->ann->email], $email->to_email);
        $this->assertSame($this->ann->getKey(), $email->user_id);
        $this->assertStringContainsString('9h 00m', $email->html_body);
        $this->assertStringContainsString('date=2026-10-05', $email->html_body);
        $this->assertStringContainsString('Alice Admin', $email->html_body);

        $this->actingAs($this->manager)->post(route('long-days.check', [$this->ann, '2026-10-05']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');
        $this->assertSame(1, OutgoingEmail::count());

        $this->assertTrue(collect($this->days($this->admin))->firstWhere('name', 'Ann Active')['asked']);
    }

    public function test_nothing_happens_for_a_day_that_is_not_above_the_limit()
    {
        $this->log($this->bob, '2026-10-06', 480);

        $this->actingAs($this->admin)->post(route('long-days.review', [$this->bob, '2026-10-06']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');
        $this->actingAs($this->admin)->post(route('long-days.check', [$this->bob, '2026-10-06']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

        $this->assertSame(0, LongDayReview::count());
        $this->assertSame(0, OutgoingEmail::count());
    }

    public function test_only_people_who_may_manage_that_persons_time_can_act_on_their_days()
    {
        $this->log($this->ann, '2026-10-05', 540);
        $this->log($this->cara, '2026-10-07', 600, $this->other);

        foreach (['review', 'check'] as $action) {
            $this->actingAs($this->manager)->post(route("long-days.$action", [$this->cara, '2026-10-07']))->assertForbidden();
            $this->actingAs($this->manager)->post(route("long-days.$action", [$this->admin, '2026-10-07']))->assertForbidden();
            $this->actingAs($this->manager)->post(route("long-days.$action", [$this->manager, '2026-10-07']))->assertForbidden();
            $this->actingAs($this->ann)->post(route("long-days.$action", [$this->ann, '2026-10-05']))->assertForbidden();
        }

        $this->assertSame(0, LongDayReview::count());
        $this->assertSame(0, OutgoingEmail::count());
    }
}
