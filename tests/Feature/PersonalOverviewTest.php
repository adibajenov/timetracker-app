<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\MonthApproval;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $acme;

    private Project $phase;

    private Activity $development;

    private Activity $design;

    private Activity $vacation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->user = User::factory()->create(['name' => 'Una User']);
        $this->acme = Project::factory()->withPeople([$this->user])->create(['name' => 'Acme']);
        $this->phase = Project::factory()->subProjectOf($this->acme)->create(['name' => 'Phase 1']);
        $this->development = Activity::factory()->create(['name' => 'Development']);
        $this->design = Activity::factory()->create(['name' => 'Design']);
        $this->vacation = Activity::factory()->create(['name' => 'Vacation']);

        foreach ([$this->development, $this->design, $this->vacation] as $activity) {
            $this->acme->activities()->attach($activity->getKey());
        }
    }

    private function log(string $date, int $minutes, Project $project, Activity $activity, ?User $user = null): TimeEntry
    {
        return TimeEntry::factory()->create([
            'user_id' => ($user ?? $this->user)->getKey(), 'project_id' => $project->getKey(), 'activity_id' => $activity->getKey(),
            'date' => $date, 'duration_minutes' => $minutes,
        ]);
    }

    private function seedMonth(): void
    {
        foreach (['05', '06', '07'] as $day) {
            $this->log("2026-10-$day", 480, $this->acme, $this->development);
        }
        $this->log('2026-10-20', 240, $this->phase, $this->design);
        $this->log('2026-10-21', 240, $this->acme, $this->vacation);
        $this->log('2026-09-01', 480, $this->acme, $this->vacation);
        $this->log('2026-12-24', 480, $this->acme, $this->vacation);
        $this->log('2025-07-01', 480, $this->acme, $this->vacation);
        $this->log('2026-10-30', 480, $this->acme, $this->development);
    }

    /**
     * @return array<string, mixed>
     */
    private function me(array $query = [], ?User $actor = null): array
    {
        $captured = null;

        $this->actingAs($actor ?? $this->user)->get(route('dashboard', $query))
            ->assertInertia(function (Assert $page) use (&$captured) {
                $captured = $page->toArray()['props']['me'] ?? null;

                return $page;
            });

        return $captured ?? [];
    }

    public function test_the_status_shows_when_last_month_can_still_be_edited_and_whether_it_is_approved()
    {
        $status = $this->me()['status'];

        $this->assertSame('October 2026', $status['current']['label']);
        $this->assertSame('September 2026', $status['previous']['label']);
        $this->assertFalse($status['previous']['approved']);
        $this->assertSame('31 Oct', $status['previous']['editableUntil']);

        MonthApproval::create(['user_id' => $this->user->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->user->getKey(), 'approved_at' => now()]);

        $status = $this->me()['status'];
        $this->assertTrue($status['previous']['approved']);
        $this->assertNull($status['previous']['editableUntil']);
    }

    public function test_progress_is_measured_against_eight_hours_per_weekday_up_to_today()
    {
        $this->seedMonth();

        $progress = $this->me()['progress'];

        // 20 weekdays from 1 to 28 October; 1440 + 240 + 240 minutes logged, the 30th is ignored.
        $this->assertSame(9600, $progress['expectedMinutes']);
        $this->assertSame(1920, $progress['loggedMinutes']);
        $this->assertSame(20, $progress['percent']);
    }

    public function test_the_days_of_the_month_have_a_state_each()
    {
        $this->seedMonth();

        $days = collect($this->me()['days'])->keyBy('date');

        $this->assertCount(22, $days);
        foreach (['2026-10-05', '2026-10-06', '2026-10-07', '2026-10-20', '2026-10-21'] as $date) {
            $this->assertSame('logged', $days[$date]['state']);
        }
        $this->assertSame('gap', $days['2026-10-01']['state']);
        $this->assertSame('today', $days['2026-10-28']['state']);
        $this->assertSame('future', $days['2026-10-30']['state']);
        $this->assertArrayNotHasKey('2026-10-03', $days->all()); // a Saturday
    }

    public function test_vacation_counts_this_year_only_and_splits_taken_from_planned()
    {
        $this->seedMonth();

        $vacation = $this->me()['vacation'];

        $this->assertSame(720, $vacation['takenMinutes']);
        $this->assertSame(1.5, $vacation['takenDays']);
        $this->assertSame(480, $vacation['plannedMinutes']);
        $this->assertEquals(1.0, $vacation['plannedDays']);

        DB::table('time_entries')->delete();
        DB::table('activity_project')->where('activity_id', $this->vacation->getKey())->delete();
        Activity::where('name', 'Vacation')->delete();

        $this->assertNull($this->me()['vacation']);
    }

    public function test_shortcuts_are_the_most_used_combinations_of_the_last_60_days()
    {
        $this->seedMonth();

        $shortcuts = $this->me()['shortcuts'];

        $this->assertSame([
            ['projectId' => $this->acme->getKey(), 'subProjectId' => null, 'activityId' => $this->development->getKey()],
            ['projectId' => $this->acme->getKey(), 'subProjectId' => null, 'activityId' => $this->vacation->getKey()],
            ['projectId' => $this->acme->getKey(), 'subProjectId' => $this->phase->getKey(), 'activityId' => $this->design->getKey()],
        ], $shortcuts);
    }

    public function test_only_the_three_most_used_shortcuts_are_offered_and_ties_go_to_the_most_recent()
    {
        $this->seedMonth();
        $testing = Activity::factory()->create(['name' => 'Testing']);
        $this->log('2026-10-22', 60, $this->acme, $testing);

        $shortcuts = $this->me()['shortcuts'];

        $this->assertCount(3, $shortcuts);
        $this->assertSame($testing->getKey(), $shortcuts[2]['activityId']);
    }

    public function test_repeat_is_offered_only_for_an_empty_day_with_an_earlier_day_to_copy()
    {
        $this->seedMonth();

        $this->assertSame(
            ['from' => '2026-10-21', 'label' => 'Wed 21 Oct', 'count' => 1, 'minutes' => 240],
            $this->me()['repeat'],
        );

        $this->assertNull($this->me(['date' => '2026-10-21'])['repeat']); // the day already has time
        $this->assertNull($this->me(['date' => '2026-10-29'])['repeat']); // a future day
        $this->assertNull($this->me(actor: User::factory()->create())['repeat']); // nothing to copy
    }

    public function test_repeat_copies_the_entries_through_the_normal_rules_and_audits_them()
    {
        $this->seedMonth();

        $this->actingAs($this->user)->from(route('dashboard'))
            ->post(route('timesheet.repeat'), ['date' => '2026-10-28', 'source' => '2026-10-20', 'from' => 'dashboard'])
            ->assertRedirect(route('dashboard', ['date' => '2026-10-28']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $copy = TimeEntry::where('user_id', $this->user->getKey())->whereDate('date', '2026-10-28')->sole();

        $this->assertSame($this->phase->getKey(), $copy->project_id);
        $this->assertSame($this->design->getKey(), $copy->activity_id);
        $this->assertSame(240, $copy->duration_minutes);
        $this->assertSame(1, AuditLog::where('action', 'time_entry.created')->count());
    }

    public function test_repeat_skips_entries_that_break_a_rule_and_says_why()
    {
        $this->seedMonth();
        $this->log('2026-10-28', 23 * 60, $this->acme, $this->development);

        $this->actingAs($this->user)->post(route('timesheet.repeat'), ['date' => '2026-10-28', 'source' => '2026-10-21'])
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

        $this->assertSame(1, TimeEntry::whereDate('date', '2026-10-28')->count());

        MonthApproval::create(['user_id' => $this->user->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->user->getKey(), 'approved_at' => now()]);

        $this->actingAs($this->user)->post(route('timesheet.repeat'), ['date' => '2026-09-02', 'source' => '2026-09-01'])
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

        $this->assertSame(0, TimeEntry::whereDate('date', '2026-09-02')->count());
    }

    public function test_repeat_needs_a_source_before_the_day_and_only_touches_the_signed_in_persons_time()
    {
        $this->seedMonth();

        $this->actingAs($this->user)->post(route('timesheet.repeat'), ['date' => '2026-10-21', 'source' => '2026-10-21'])->assertSessionHasErrors('source');

        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $this->actingAs($admin)->post(route('timesheet.repeat'), ['date' => '2026-10-28', 'source' => '2026-10-21'])
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

        $this->assertSame(0, TimeEntry::where('user_id', $admin->getKey())->count());
        $this->assertSame(0, TimeEntry::where('user_id', $this->user->getKey())->whereDate('date', '2026-10-28')->count());

        auth()->logout();
        $this->post(route('timesheet.repeat'), ['date' => '2026-10-28', 'source' => '2026-10-21'])->assertRedirect(route('login'));
    }

    public function test_the_timesheet_offers_the_same_shortcuts_and_repeat_as_the_dashboard()
    {
        $this->seedMonth();
        $me = $this->me();

        $this->actingAs($this->user)->get(route('timesheet.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('shortcuts', $me['shortcuts'])
                ->where('repeat', $me['repeat']));

        $this->actingAs($this->user)->get(route('timesheet.index', ['date' => '2026-10-21']))
            ->assertInertia(fn (Assert $page) => $page->where('repeat', null));
    }

    public function test_an_admin_viewing_someone_elses_timesheet_gets_that_persons_shortcuts_and_can_repeat_for_them()
    {
        $this->seedMonth();
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $shortcuts = $this->me()['shortcuts'];

        $this->actingAs($admin)->get(route('timesheet.index', ['user' => $this->user->getKey()]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('shortcuts', $shortcuts)
                ->where('repeat.from', '2026-10-21'));

        $this->actingAs($admin)->get(route('timesheet.index'))
            ->assertInertia(fn (Assert $page) => $page->where('shortcuts', [])->where('repeat', null));

        $this->actingAs($admin)->post(route('timesheet.repeat'), ['date' => '2026-10-28', 'source' => '2026-10-21', 'user_id' => $this->user->getKey()])
            ->assertRedirect(route('timesheet.index', ['date' => '2026-10-28', 'user' => $this->user->getKey()]))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->assertSame(1, TimeEntry::where('user_id', $this->user->getKey())->whereDate('date', '2026-10-28')->count());
        $this->assertSame(0, TimeEntry::where('user_id', $admin->getKey())->count());
    }

    public function test_repeat_for_another_person_is_refused_for_people_who_cannot_edit_their_time()
    {
        $this->seedMonth();
        $other = User::factory()->create();
        $manager = User::factory()->manager($this->acme)->create();

        foreach ([$other, $manager] as $actor) {
            $this->actingAs($actor)->post(route('timesheet.repeat'), ['date' => '2026-10-28', 'source' => '2026-10-21', 'user_id' => $this->user->getKey()])->assertForbidden();
        }

        $this->assertSame(0, TimeEntry::whereDate('date', '2026-10-28')->count());
    }

    public function test_changes_by_others_list_admin_edits_but_not_own_or_old_or_other_peoples()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Ada Admin']);
        $other = User::factory()->create();
        $this->acme->people()->attach($other->getKey());
        $payload = ['project_id' => $this->acme->getKey(), 'activity_id' => $this->development->getKey(), 'hours' => 1, 'minutes' => 0];

        $this->actingAs($this->user)->post(route('timesheet.store'), ['date' => '2026-10-26'] + $payload); // own edit
        $this->actingAs($admin)->post(route('timesheet.store'), ['date' => '2026-10-27', 'user_id' => $other->getKey()] + $payload); // someone else

        $this->assertSame([], $this->me()['changesByOthers']);

        foreach (range(1, 7) as $number) {
            $this->actingAs($admin)->post(route('timesheet.store'), ['date' => '2026-10-27', 'user_id' => $this->user->getKey(), 'hours' => 0, 'minutes' => $number] + $payload);
        }

        $old = AuditLog::query()->where('person_id', $this->user->getKey())->where('actor_id', $admin->getKey())->first();
        DB::table('audit_logs')->where('id', $old->getKey())->update(['created_at' => now()->subDays(40)]);

        $changes = $this->me()['changesByOthers'];

        $this->assertCount(5, $changes);
        $this->assertSame('Time entry added', $changes[0]['action']);
        $this->assertSame('Ada Admin', $changes[0]['who']);
        $this->assertSame('27 Oct · Acme · Development', $changes[0]['summary']);
        $this->assertSame('+0h 07m', $changes[0]['change']);
    }

    public function test_only_people_who_track_time_get_the_personal_overview()
    {
        $this->actingAs(User::factory()->withRole(UserRole::Owner)->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->missing('me'));

        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->has('me.progress')->has('me.days'));
    }
}
