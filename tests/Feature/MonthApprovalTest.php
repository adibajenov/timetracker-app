<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\MonthApproval;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $member;

    private Project $project;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->manager = User::factory()->create(['name' => 'Jane Manager']);
        $this->member = User::factory()->create(['name' => 'John Smith']);
        $this->project = Project::factory()->withPeople([$this->member], [$this->manager])->create(['name' => 'Acme']);
        $this->activity = Activity::factory()->create(['name' => 'Development']);
        $this->project->activities()->attach($this->activity->getKey());
    }

    private function admin(): User
    {
        return User::factory()->withRole(UserRole::Admin)->create(['name' => 'Ann Admin']);
    }

    private function entry(string $date, int $minutes = 480, ?User $person = null, ?Project $project = null): TimeEntry
    {
        return TimeEntry::factory()->create([
            'user_id' => ($person ?? $this->member)->getKey(),
            'project_id' => ($project ?? $this->project)->getKey(),
            'activity_id' => $this->activity->getKey(),
            'date' => $date,
            'duration_minutes' => $minutes,
        ]);
    }

    private function version(User $person, string $month = '2026-09'): string
    {
        return $this->actingAs($this->admin())->get(route('month-approval.show', [$person, $month]))->viewData('page')['props']['version'];
    }

    public function test_guests_and_plain_users_cannot_open_month_approval()
    {
        $this->get(route('month-approval.index'))->assertRedirect(route('login'));

        $this->actingAs($this->member)->get(route('month-approval.index'))->assertForbidden();
        $this->actingAs($this->member)->get(route('month-approval.show', [$this->member, '2026-09']))->assertForbidden();
        $this->actingAs($this->member)->post(route('month-approval.approve', [$this->member, '2026-09']), ['version' => 'x'])->assertForbidden();

        $this->assertSame(0, MonthApproval::count());
    }

    public function test_the_list_defaults_to_the_previous_month_and_offers_only_past_months()
    {
        $this->entry('2026-07-05');

        $this->actingAs($this->admin())->get(route('month-approval.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('month-approval/index')
                ->where('month', '2026-09')
                ->where('months', [
                    ['value' => '2026-09', 'label' => 'September 2026'],
                    ['value' => '2026-08', 'label' => 'August 2026'],
                    ['value' => '2026-07', 'label' => 'July 2026'],
                ]));

        $this->actingAs($this->admin())->get(route('month-approval.index', ['month' => '2026-10']))
            ->assertInertia(fn (Assert $page) => $page->where('month', '2026-09'));
        $this->actingAs($this->admin())->get(route('month-approval.index', ['month' => '2026-07']))
            ->assertInertia(fn (Assert $page) => $page->where('month', '2026-07'));
    }

    public function test_admins_see_everyone_and_managers_their_team_plus_themselves()
    {
        $outsider = User::factory()->create(['name' => 'Olga Outsider']);
        Project::factory()->withPeople([$outsider])->create();

        $names = fn (User $actor) => collect($this->actingAs($actor)->get(route('month-approval.index'))->viewData('page')['props']['people'])->pluck('name')->sort()->values()->all();

        $this->assertSame(['Jane Manager', 'John Smith', 'Olga Outsider'], $names($this->admin()));
        $this->assertSame(['Jane Manager', 'John Smith'], $names($this->manager));
    }

    public function test_admins_have_no_month_approval_even_when_they_manage_a_project()
    {
        $plain = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Pat Plain Admin']);
        $managing = User::factory()->withRole(UserRole::Admin)->manager($this->project)->create(['name' => 'Mia Managing Admin']);
        $viewer = $this->admin();

        $names = fn (User $actor) => collect($this->actingAs($actor)->get(route('month-approval.index'))->viewData('page')['props']['people'])->pluck('name')->all();

        $this->assertNotContains('Pat Plain Admin', $names($viewer));
        $this->assertNotContains('Mia Managing Admin', $names($viewer));
        $this->assertNotContains('Mia Managing Admin', $names($this->manager));

        foreach ([$plain, $managing] as $person) {
            foreach ([$viewer, $person] as $actor) {
                $this->actingAs($actor)->get(route('month-approval.show', [$person, '2026-09']))->assertForbidden();
                $this->actingAs($actor)->post(route('month-approval.approve', [$person, '2026-09']), ['version' => 'x'])->assertForbidden();
            }

            $this->actingAs($viewer)->get(route('people.show', $person))
                ->assertInertia(fn (Assert $page) => $page->where('months.1.status', 'not_required')->where('months.1.canReview', false));
        }

        $this->assertSame(0, MonthApproval::count());
    }

    public function test_the_list_shows_totals_projects_and_who_approved()
    {
        $this->entry('2026-09-01', 480);
        $this->entry('2026-09-02', 90);
        $this->entry('2026-10-01', 600);
        MonthApproval::create(['user_id' => $this->manager->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->manager->getKey(), 'approved_at' => now()]);
        MonthApproval::create(['user_id' => $this->member->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->manager->getKey(), 'approved_at' => now()]);

        $people = collect($this->actingAs($this->manager)->get(route('month-approval.index'))->viewData('page')['props']['people'])->keyBy('name');

        $this->assertSame(570, $people['John Smith']['minutes']);
        $this->assertSame(['Acme'], $people['John Smith']['projects']);
        $this->assertTrue($people['John Smith']['approved']);
        $this->assertSame('Jane Manager', $people['John Smith']['approvedBy']);
        $this->assertFalse($people['John Smith']['selfApproved']);
        $this->assertTrue($people['Jane Manager']['selfApproved']);
    }

    public function test_the_review_shows_every_entry_subtotals_gaps_and_long_days()
    {
        $sub = Project::factory()->subProjectOf($this->project)->create(['name' => 'Phase 1']);
        $this->entry('2026-09-01', 480);
        $this->entry('2026-09-02', 360);
        $this->entry('2026-09-02', 120, null, $sub);
        $this->entry('2026-09-03', 630);
        $this->entry('2026-09-05', 60);

        $this->actingAs($this->manager)->get(route('month-approval.show', [$this->member, '2026-09']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('month-approval/show')
                ->where('monthLabel', 'September 2026')
                ->where('total', 480 + 360 + 120 + 630 + 60)
                ->where('byProject', [['name' => 'Acme', 'minutes' => 1650]])
                ->where('days.0.date', '2026-09-01')
                ->where('days.0.subtotal', 480)
                ->where('days.0.aboveLimit', false)
                ->where('days.1.subtotal', 480)
                ->has('days.1.entries', 2)
                ->where('days.1.entries.1.projectLabel', 'Acme › Phase 1')
                ->where('days.2.aboveLimit', true)
                ->where('days.3.date', '2026-09-04')
                ->where('days.3.isGap', true)
                ->where('days.4.date', '2026-09-05')
                ->where('days.4.isGap', false)
                ->where('days.5.date', '2026-09-07')
                ->where('days.5.isGap', true)
                ->where('canApprove', true)
                ->where('canUnapprove', false)
                ->where('isSelf', false));
    }

    public function test_the_review_marks_entries_changed_after_the_month_ended()
    {
        $entry = $this->entry('2026-09-10', 60);
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('timesheet.update', $entry), [
            'user_id' => $this->member->getKey(), 'date' => '2026-09-10', 'project_id' => $this->project->getKey(),
            'activity_id' => $this->activity->getKey(), 'hours' => 2, 'minutes' => 0,
        ])->assertSessionHasNoErrors();

        $days = collect($this->actingAs($admin)->get(route('month-approval.show', [$this->member, '2026-09']))->viewData('page')['props']['days']);
        $changed = $days->firstWhere('date', '2026-09-10')['entries'][0]['changed'];

        $this->assertSame('Ann Admin', $changed['by']);
        $this->assertFalse($changed['added']);
    }

    public function test_only_months_that_have_ended_can_be_reviewed_or_approved()
    {
        $admin = $this->admin();

        foreach (['2026-10', '2026-11', 'bad'] as $month) {
            $this->actingAs($admin)->get(route('month-approval.show', [$this->member, $month]))->assertNotFound();
        }

        $this->actingAs($admin)->post(route('month-approval.approve', [$this->member, '2026-10']), ['version' => 'x'])->assertNotFound();
        $this->assertSame(0, MonthApproval::count());
    }

    public function test_a_manager_approves_a_team_member_and_the_month_locks()
    {
        $this->entry('2026-09-10');
        $version = $this->version($this->member);

        $this->actingAs($this->manager)->post(route('month-approval.approve', [$this->member, '2026-09']), ['version' => $version])
            ->assertRedirect(route('month-approval.index', ['month' => '2026-09']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $approval = MonthApproval::firstOrFail();
        $this->assertTrue($approval->approved);
        $this->assertSame($this->member->getKey(), $approval->user_id);
        $this->assertSame($this->manager->getKey(), $approval->approved_by);
        $this->assertSame('2026-09-01', $approval->month->toDateString());

        $log = AuditLog::firstWhere('action', AuditAction::MonthApproved->value);
        $this->assertSame($this->member->getKey(), $log->person_id);
        $this->assertSame($this->manager->getKey(), $log->actor_id);
        $this->assertSame('John Smith · September 2026', $log->subject_summary);

        $this->actingAs($this->member)->post(route('timesheet.store'), [
            'date' => '2026-09-12', 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(), 'hours' => 1, 'minutes' => 0,
        ])->assertSessionHasErrors('date');
    }

    public function test_the_version_must_match_so_a_month_changed_after_opening_is_not_approved()
    {
        $this->entry('2026-09-10');
        $version = $this->version($this->member);

        $this->entry('2026-09-11');

        $this->actingAs($this->manager)->post(route('month-approval.approve', [$this->member, '2026-09']), ['version' => $version])
            ->assertRedirect(route('month-approval.show', [$this->member, '2026-09']))
            ->assertSessionHas('inertia.flash_data.toast.message', 'This month changed, please review again.');

        $this->assertSame(0, MonthApproval::count());

        $fresh = $this->version($this->member);
        $this->actingAs($this->manager)->post(route('month-approval.approve', [$this->member, '2026-09']), ['version' => $fresh])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, MonthApproval::count());
    }

    public function test_an_edit_or_a_delete_also_changes_the_version()
    {
        $entry = $this->entry('2026-09-10');
        $before = $this->version($this->member);

        $entry->update(['duration_minutes' => 30]);
        $edited = $this->version($this->member);
        $this->assertNotSame($before, $edited);

        $entry->delete();
        $this->assertNotSame($edited, $this->version($this->member));
    }

    public function test_managers_can_approve_their_own_month_and_it_is_marked()
    {
        $version = $this->version($this->manager);

        $this->actingAs($this->manager)->post(route('month-approval.approve', [$this->manager, '2026-09']), ['version' => $version])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, AuditLog::where('action', AuditAction::MonthApprovedSelf->value)->count());
        $this->assertSame(0, AuditLog::where('action', AuditAction::MonthApproved->value)->count());

        $this->actingAs($this->manager)->get(route('month-approval.show', [$this->manager, '2026-09']))
            ->assertInertia(fn (Assert $page) => $page->where('isSelf', true)->where('approval.self', true)->where('canApprove', false));
    }

    public function test_managers_cannot_approve_people_outside_their_projects_and_approving_twice_changes_nothing()
    {
        $outsider = User::factory()->create();
        Project::factory()->withPeople([$outsider])->create();

        $outsiderVersion = $this->version($outsider);

        $this->actingAs($this->manager)->get(route('month-approval.show', [$outsider, '2026-09']))->assertNotFound();
        $this->actingAs($this->manager)->post(route('month-approval.approve', [$outsider, '2026-09']), ['version' => $outsiderVersion])->assertNotFound();
        $this->assertSame(0, MonthApproval::count());

        $version = $this->version($this->member);
        $this->actingAs($this->manager)->post(route('month-approval.approve', [$this->member, '2026-09']), ['version' => $version]);
        $this->actingAs($this->manager)->post(route('month-approval.approve', [$this->member, '2026-09']), ['version' => $version]);

        $this->assertSame(1, MonthApproval::count());
        $this->assertSame(1, AuditLog::where('action', AuditAction::MonthApproved->value)->count());
    }

    public function test_the_version_is_required()
    {
        $this->actingAs($this->manager)->post(route('month-approval.approve', [$this->member, '2026-09']), [])->assertSessionHasErrors('version');

        $this->assertSame(0, MonthApproval::count());
    }

    public function test_only_admins_can_unapprove_and_the_month_opens_again()
    {
        MonthApproval::create(['user_id' => $this->member->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->manager->getKey(), 'approved_at' => now()]);
        $admin = $this->admin();

        $this->actingAs($this->manager)->delete(route('month-approval.unapprove', [$this->member, '2026-09']))->assertForbidden();
        $this->assertTrue(MonthApproval::firstOrFail()->approved);

        $this->actingAs($this->manager)->get(route('month-approval.show', [$this->member, '2026-09']))
            ->assertInertia(fn (Assert $page) => $page->where('canUnapprove', false)->where('canApprove', false)->where('approval.by', 'Jane Manager'));

        $this->actingAs($admin)->delete(route('month-approval.unapprove', [$this->member, '2026-09']))
            ->assertRedirect(route('month-approval.show', [$this->member, '2026-09']));

        $this->assertFalse(MonthApproval::firstOrFail()->approved);
        $log = AuditLog::firstWhere('action', AuditAction::MonthUnapproved->value);
        $this->assertSame('Jane Manager', $log->before['approved_by']);
        $this->assertSame($this->member->getKey(), $log->person_id);

        $this->actingAs($this->member)->post(route('timesheet.store'), [
            'date' => '2026-09-12', 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(), 'hours' => 1, 'minutes' => 0,
        ])->assertSessionHasNoErrors();

        $version = $this->version($this->member);
        $this->actingAs($this->admin())->post(route('month-approval.approve', [$this->member, '2026-09']), ['version' => $version]);
        $this->assertTrue(MonthApproval::firstOrFail()->approved);
        $this->assertSame(1, MonthApproval::count());
    }

    public function test_the_person_page_shows_the_month_status()
    {
        MonthApproval::create(['user_id' => $this->member->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->manager->getKey(), 'approved_at' => now()]);

        $this->actingAs($this->admin())->get(route('people.show', $this->member))
            ->assertInertia(fn (Assert $page) => $page
                ->where('months.0.month', '2026-10')
                ->where('months.0.status', 'in_progress')
                ->where('months.1.month', '2026-09')
                ->where('months.1.status', 'approved')
                ->where('months.1.canReview', true));

        $this->actingAs($this->manager)->get(route('people.show', $this->member))
            ->assertInertia(fn (Assert $page) => $page->where('months.1.canReview', true));
    }

    public function test_the_high_daily_hours_setting_drives_the_highlight()
    {
        $this->entry('2026-09-01', 600);
        Setting::put(Setting::HIGH_DAILY_HOURS_THRESHOLD, '11');

        $this->actingAs($this->admin())->get(route('month-approval.show', [$this->member, '2026-09']))
            ->assertInertia(fn (Assert $page) => $page->where('days.0.aboveLimit', false)->where('highDailyHours', 11));
    }

    public function test_an_entry_on_the_last_day_of_the_month_is_included()
    {
        $this->entry('2026-09-30', 120);

        $this->actingAs($this->admin())->get(route('month-approval.show', [$this->member, '2026-09']))
            ->assertInertia(fn (Assert $page) => $page->where('total', 120)->where('days.0.date', '2026-09-01'));

        $people = collect($this->actingAs($this->admin())->get(route('month-approval.index'))->viewData('page')['props']['people'])->keyBy('name');
        $this->assertSame(120, $people['John Smith']['minutes']);
    }

    public function test_the_owners_time_does_not_need_approval()
    {
        $owner = User::factory()->withRole(UserRole::Owner)->create(['name' => 'Olive Owner']);
        $this->entry('2026-09-10', 480, $owner);

        $names = fn (User $actor) => collect($this->actingAs($actor)->get(route('month-approval.index'))->viewData('page')['props']['people'])->pluck('name')->all();

        $this->assertNotContains('Olive Owner', $names($this->admin()));
        $this->assertNotContains('Olive Owner', $names($owner));

        foreach ([$this->admin(), $owner] as $actor) {
            $this->actingAs($actor)->get(route('month-approval.show', [$owner, '2026-09']))->assertForbidden();
            $this->actingAs($actor)->post(route('month-approval.approve', [$owner, '2026-09']), ['version' => 'x'])->assertForbidden();
        }

        $this->assertSame(0, MonthApproval::count());

        $this->actingAs($this->admin())->get(route('people.show', $owner))
            ->assertInertia(fn (Assert $page) => $page
                ->where('months.0.status', 'not_required')
                ->where('months.1.status', 'not_required')
                ->where('months.1.canReview', false));
    }
}
