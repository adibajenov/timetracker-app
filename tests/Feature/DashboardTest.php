<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\MonthApproval;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->user = User::factory()->create(['name' => 'John Smith']);
        $this->project = Project::factory()->withPeople([$this->user])->create(['name' => 'Acme']);
        $this->activity = Activity::factory()->create(['name' => 'Development']);
    }

    private function log(string $date, int $minutes, array $overrides = []): TimeEntry
    {
        return TimeEntry::factory()->create($overrides + [
            'user_id' => $this->user->getKey(),
            'project_id' => $this->project->getKey(),
            'activity_id' => $this->activity->getKey(),
            'date' => $date,
            'duration_minutes' => $minutes,
        ]);
    }

    public function test_guests_are_sent_to_login_and_the_home_address_leads_to_the_dashboard()
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('home'))->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_it_shows_the_totals_for_today_this_week_and_this_month()
    {
        $this->log('2026-10-28', 150);
        $this->log('2026-10-28', 60, ['billable' => false]);
        $this->log('2026-10-26', 480);
        $this->log('2026-10-02', 300);
        $this->log('2026-09-30', 600);
        TimeEntry::factory()->create(['date' => '2026-10-28', 'duration_minutes' => 999]);

        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('userName', 'John Smith')
                ->where('totals.today', 210)
                ->where('totals.week', 690)
                ->where('totals.month', 990)
                ->where('totals.billablePercent', 94)
                ->where('monthLabel', 'October 2026'));
    }

    public function test_the_billable_share_is_empty_without_time()
    {
        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('totals.month', 0)->where('totals.billablePercent', null)->missing('recent')->where('byProject', []));
    }

    public function test_it_lists_the_top_projects_of_the_month_and_no_recent_entries()
    {
        $globex = Project::factory()->withPeople([$this->user])->create(['name' => 'Globex']);
        $sub = Project::factory()->subProjectOf($this->project)->create(['name' => 'Phase 1']);

        $this->log('2026-10-28', 60, ['notes' => 'Latest']);
        $this->log('2026-10-27', 120, ['project_id' => $sub->getKey()]);
        $this->log('2026-10-20', 600, ['project_id' => $globex->getKey()]);
        $this->log('2026-09-20', 900);

        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('recent')
                ->where('byProject', [
                    ['name' => 'Globex', 'minutes' => 600],
                    ['name' => 'Acme', 'minutes' => 180],
                ]));
    }

    public function test_it_points_out_recent_weekdays_without_time()
    {
        foreach (['2026-10-27', '2026-10-26', '2026-10-23', '2026-10-22', '2026-10-20', '2026-10-19', '2026-10-16', '2026-10-15', '2026-10-14'] as $day) {
            $this->log($day, 60);
        }

        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('missingDays.count', 1)->where('missingDays.latest', '2026-10-21'));
    }

    public function test_approved_months_are_not_reported_as_missing_days()
    {
        $this->travelTo('2026-10-05 10:00:00');
        MonthApproval::create(['user_id' => $this->user->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->user->getKey(), 'approved_at' => now()]);

        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('missingDays.count', 2)
                ->where('missingDays.latest', '2026-10-02')
                ->where('previousMonth.label', 'September 2026')
                ->where('previousMonth.approved', true));
    }

    public function test_the_previous_month_status_is_shown_to_everyone()
    {
        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('previousMonth.approved', false)->missing('approvals'));
    }

    public function test_waiting_approvals_are_in_needs_attention_of_the_administration_and_my_projects_tabs_not_on_my_time()
    {
        $manager = User::factory()->manager($this->project)->create();
        $outsider = User::factory()->create();
        Project::factory()->withPeople([$outsider])->create();
        MonthApproval::create(['user_id' => $this->user->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $manager->getKey(), 'approved_at' => now()]);

        $this->actingAs($manager)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'my-time')->missing('approvals'));

        $this->actingAs($manager)->get(route('dashboard', ['tab' => 'my-projects']))
            ->assertInertia(fn (Assert $page) => $page->where('manager.approval.waiting', 1)->where('manager.approval.label', 'September 2026'));

        $admin = User::factory()->withRole(UserRole::Admin)->manager()->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'my-time')->missing('approvals'));

        $this->actingAs($admin)->get(route('dashboard', ['tab' => 'administration']))
            ->assertInertia(fn (Assert $page) => $page->where('overview.approval.waiting', 2)->where('overview.approval.label', 'September 2026'));
    }

    public function test_entries_on_the_last_day_of_a_month_are_counted()
    {
        $this->log('2026-10-31', 120);
        $this->log('2026-10-01', 60);

        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('totals.month', 180));

        $this->actingAs($this->user)->get(route('timesheet.index', ['date' => '2026-10-15']))
            ->assertInertia(fn (Assert $page) => $page->where('calendar.monthTotal', 180));
    }

    public function test_the_shared_application_name_is_not_replaced()
    {
        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('name', config('app.name'))->where('userName', 'John Smith'));
    }

    public function test_the_quick_add_panel_shows_the_days_entries_and_total_and_can_open_another_day()
    {
        $this->log('2026-10-28', 150, ['notes' => 'Today']);
        $this->log('2026-10-28', 60);
        $this->log('2026-10-27', 480);

        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('panel.date', '2026-10-28')
                ->where('panel.dayTotal', 210)
                ->has('panel.entries', 2)
                ->where('panel.month.status', 'open')
                ->where('panel.dateRange.min', '2026-09-01')
                ->has('panel.projects', 2)
                ->where('person.isSelf', true)
                ->where('totals.today', 210));

        $this->actingAs($this->user)->get(route('dashboard', ['date' => '2026-10-27']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('panel.date', '2026-10-27')
                ->where('panel.dayTotal', 480)
                ->where('totals.today', 210));

        $this->actingAs($this->user)->get(route('dashboard', ['date' => 'nonsense']))->assertSessionHasErrors('date');
    }

    public function test_adding_from_the_dashboard_returns_to_the_dashboard_on_that_day()
    {
        $this->project->activities()->attach($this->activity->getKey());
        $payload = [
            'date' => '2026-10-27', 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(),
            'hours' => 2, 'minutes' => 0, 'from' => 'dashboard',
        ];

        $this->actingAs($this->user)->post(route('timesheet.store'), $payload)
            ->assertRedirect(route('dashboard', ['date' => '2026-10-27']))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $entry = TimeEntry::firstOrFail();

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), ['hours' => 3] + $payload)
            ->assertRedirect(route('dashboard', ['date' => '2026-10-27']));
        $this->assertSame(180, $entry->fresh()->duration_minutes);

        $this->actingAs($this->user)->delete(route('timesheet.destroy', ['entry' => $entry, 'from' => 'dashboard']))
            ->assertRedirect(route('dashboard', ['date' => '2026-10-27']));
        $this->assertModelMissing($entry);
    }

    public function test_the_return_page_is_limited_to_the_dashboard_and_other_people_stay_on_the_timesheet()
    {
        $this->project->activities()->attach($this->activity->getKey());
        $payload = ['date' => '2026-10-27', 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(), 'hours' => 1, 'minutes' => 0];

        $this->actingAs($this->user)->post(route('timesheet.store'), ['from' => 'elsewhere'] + $payload)->assertSessionHasErrors('from');

        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $this->actingAs($admin)->post(route('timesheet.store'), ['from' => 'dashboard', 'user_id' => $this->user->getKey()] + $payload)
            ->assertRedirect(route('timesheet.index', ['date' => '2026-10-27', 'user' => $this->user->getKey()]));
    }

    public function test_the_owner_gets_the_company_overview_and_not_the_personal_panels()
    {
        $owner = User::factory()->withRole(UserRole::Owner)->create();

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('tracksTime', false)
                ->has('overview')
                ->missing('recent')->missing('panel')->missing('totals')->missing('byProject')->missing('missingDays'));
    }
}
