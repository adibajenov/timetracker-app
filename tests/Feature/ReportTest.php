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

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $john;

    private User $mary;

    private Project $acme;

    private Project $globex;

    private Activity $development;

    private Activity $design;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Ann Admin']);
        $this->manager = User::factory()->create(['name' => 'Jane Manager']);
        $this->john = User::factory()->create(['name' => 'John Smith']);
        $this->mary = User::factory()->create(['name' => 'Mary Jones']);
        $this->acme = Project::factory()->withPeople([$this->john], [$this->manager])->create(['name' => 'Acme']);
        $this->globex = Project::factory()->withPeople([$this->mary])->create(['name' => 'Globex']);
        $this->development = Activity::factory()->create(['name' => 'Development']);
        $this->design = Activity::factory()->create(['name' => 'Design']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function entry(User $person, Project $project, string $date, int $minutes, array $overrides = []): TimeEntry
    {
        return TimeEntry::factory()->create($overrides + [
            'user_id' => $person->getKey(),
            'project_id' => $project->getKey(),
            'activity_id' => $this->development->getKey(),
            'date' => $date,
            'duration_minutes' => $minutes,
            'billable' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function props(User $actor, array $query = []): array
    {
        return $this->actingAs($actor)->get(route('report.index', $query))->assertOk()->viewData('page')['props'];
    }

    public function test_guests_are_sent_to_login_and_everyone_signed_in_can_open_the_report()
    {
        $this->get(route('report.index'))->assertRedirect(route('login'));

        foreach ([$this->admin, $this->manager, $this->john] as $person) {
            $this->actingAs($person)->get(route('report.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('report/index'));
        }
    }

    public function test_it_opens_on_this_month_grouped_by_project_with_the_summary()
    {
        $this->entry($this->john, $this->acme, '2026-10-01', 480);
        $this->entry($this->john, $this->acme, '2026-10-31', 120, ['billable' => false]);
        $this->entry($this->mary, $this->globex, '2026-10-15', 90);
        $this->entry($this->mary, $this->globex, '2026-09-30', 600);
        $this->entry($this->mary, $this->globex, '2026-11-01', 600);

        $props = $this->props($this->admin);

        $this->assertSame('month', $props['filters']['preset']);
        $this->assertSame('2026-10-01', $props['filters']['from']);
        $this->assertSame('2026-10-31', $props['filters']['to']);
        $this->assertSame('project', $props['filters']['group']);
        $this->assertEquals(['total' => 690, 'billable' => 570, 'nonBillable' => 120, 'entries' => 3], $props['summary']);
        $this->assertSame(['Acme', 'Globex'], collect($props['groups'])->pluck('label')->all());
        $this->assertSame(['billable' => 480, 'nonBillable' => 120, 'total' => 600], collect($props['groups'][0])->only(['billable', 'nonBillable', 'total'])->all());
        $this->assertSame('1 Oct – 31 Oct 2026', $props['rangeLabel']);
    }

    public function test_admins_see_everyone_managers_their_projects_plus_their_own_and_users_only_their_own()
    {
        $this->entry($this->john, $this->acme, '2026-10-05', 60);
        $this->entry($this->mary, $this->globex, '2026-10-05', 120);
        $this->entry($this->manager, $this->globex, '2026-10-06', 30);
        $this->entry($this->mary, Project::internal(), '2026-10-07', 240);

        $totals = fn (User $actor) => $this->props($actor)['summary']['total'];

        $this->assertSame(450, $totals($this->admin));
        $this->assertSame(90, $totals($this->manager));
        $this->assertSame(60, $totals($this->john));
        $this->assertSame(360, $totals($this->mary));
    }

    public function test_a_manager_sees_other_peoples_time_on_their_projects_including_sub_projects()
    {
        $sub = Project::factory()->subProjectOf($this->acme)->create(['name' => 'Phase 1']);
        $this->entry($this->john, $sub, '2026-10-05', 60);
        $this->entry($this->mary, $this->globex, '2026-10-05', 600);

        $props = $this->props($this->manager);

        $this->assertSame(60, $props['summary']['total']);
        $this->assertSame('Acme › Phase 1', $props['groups'][0]['label']);
        $this->assertTrue($props['canFilterByPerson']);
        $this->assertEqualsCanonicalizing(['Jane Manager', 'John Smith'], collect($props['options']['people'])->pluck('name')->all());
    }

    public function test_users_get_no_person_filter_and_cannot_widen_their_view()
    {
        $this->entry($this->john, $this->acme, '2026-10-05', 60);
        $this->entry($this->mary, $this->globex, '2026-10-05', 120);

        $props = $this->props($this->john, ['person' => $this->mary->getKey()]);

        $this->assertFalse($props['canFilterByPerson']);
        $this->assertSame([], $props['options']['people']);
        $this->assertSame(60, $props['summary']['total']);
        $this->assertSame(['Acme', 'Internal'], collect($props['options']['projects'])->pluck('name')->sort()->values()->all());
    }

    public function test_the_presets_cover_the_week_month_quarter_and_year_with_working_arrows()
    {
        $cases = [
            'week' => ['2026-10-26', '2026-11-01', '2026-10-19', '2026-10-25', '2026-11-02', '2026-11-08'],
            'month' => ['2026-10-01', '2026-10-31', '2026-09-01', '2026-09-30', '2026-11-01', '2026-11-30'],
            'quarter' => ['2026-10-01', '2026-12-31', '2026-07-01', '2026-09-30', '2027-01-01', '2027-03-31'],
            'year' => ['2026-01-01', '2026-12-31', '2025-01-01', '2025-12-31', '2027-01-01', '2027-12-31'],
        ];

        foreach ($cases as $preset => [$from, $to, $prevFrom, $prevTo, $nextFrom, $nextTo]) {
            $props = $this->props($this->admin, ['preset' => $preset]);

            $this->assertSame([$from, $to], [$props['filters']['from'], $props['filters']['to']], $preset);
            $this->assertSame(['from' => $prevFrom, 'to' => $prevTo], $props['previous'], $preset);
            $this->assertSame(['from' => $nextFrom, 'to' => $nextTo], $props['next'], $preset);
        }
    }

    public function test_a_custom_range_is_used_as_given_and_its_arrows_move_by_its_length()
    {
        $this->entry($this->john, $this->acme, '2026-10-10', 60);
        $this->entry($this->john, $this->acme, '2026-10-20', 60);

        $props = $this->props($this->admin, ['preset' => 'custom', 'from' => '2026-10-10', 'to' => '2026-10-19']);

        $this->assertSame(60, $props['summary']['total']);
        $this->assertSame(['from' => '2026-09-30', 'to' => '2026-10-09'], $props['previous']);
        $this->assertSame(['from' => '2026-10-20', 'to' => '2026-10-29'], $props['next']);
    }

    public function test_the_period_is_validated()
    {
        $this->actingAs($this->admin)->get(route('report.index', ['from' => '2026-10-10', 'to' => '2026-10-01']))->assertSessionHasErrors('to');
        $this->actingAs($this->admin)->get(route('report.index', ['from' => '2026-10-10']))->assertSessionHasErrors('to');
        $this->actingAs($this->admin)->get(route('report.index', ['from' => '2020-01-01', 'to' => '2026-10-01']))->assertSessionHasErrors('to');
        $this->actingAs($this->admin)->get(route('report.index', ['group' => 'nonsense']))->assertSessionHasErrors('group');
    }

    public function test_it_groups_by_resource_activity_and_sub_project_and_by_period()
    {
        $sub = Project::factory()->subProjectOf($this->acme)->create(['name' => 'Phase 1']);
        $this->entry($this->john, $this->acme, '2026-10-05', 60);
        $this->entry($this->john, $sub, '2026-10-06', 120, ['activity_id' => $this->design->getKey()]);
        $this->entry($this->mary, $this->globex, '2026-10-13', 30);

        $labels = fn (array $query) => collect($this->props($this->admin, $query)['groups'])->map(fn ($group) => [$group['label'], $group['total']])->all();

        $this->assertSame([['John Smith', 180], ['Mary Jones', 30]], $labels(['group' => 'resource']));
        $this->assertSame([['Design', 120], ['Development', 90]], $labels(['group' => 'activity']));
        $this->assertSame([['(no sub-project)', 90], ['Acme › Phase 1', 120]], collect($labels(['group' => 'sub_project']))->sortBy(fn ($row) => $row[0] === '(no sub-project)' ? 0 : 1)->values()->all());
        $this->assertSame([['Mon 5 Oct 2026', 60], ['Tue 6 Oct 2026', 120], ['Tue 13 Oct 2026', 30]], $labels(['group' => 'period', 'period' => 'day']));
        $this->assertSame([['Week of 5 Oct 2026', 180], ['Week of 12 Oct 2026', 30]], $labels(['group' => 'period', 'period' => 'week']));
        $this->assertSame([['October 2026', 210]], $labels(['group' => 'period', 'period' => 'month']));
    }

    public function test_sub_projects_can_be_shown_separately_or_rolled_up_under_the_parent()
    {
        $sub = Project::factory()->subProjectOf($this->acme)->create(['name' => 'Phase 1']);
        $this->entry($this->john, $this->acme, '2026-10-05', 60);
        $this->entry($this->john, $sub, '2026-10-06', 120);

        $separate = collect($this->props($this->admin)['groups'])->map(fn ($group) => [$group['label'], $group['total']])->all();
        $rolled = collect($this->props($this->admin, ['rollup' => 1])['groups'])->map(fn ($group) => [$group['label'], $group['total']])->all();

        $this->assertSame([['Acme', 60], ['Acme › Phase 1', 120]], $separate);
        $this->assertSame([['Acme', 180]], $rolled);
    }

    public function test_groups_have_one_level_only_and_a_leftover_then_parameter_is_ignored()
    {
        $this->entry($this->john, $this->acme, '2026-10-05', 60);
        $this->entry($this->manager, $this->acme, '2026-10-05', 30);
        $this->entry($this->mary, $this->globex, '2026-10-05', 45);

        $groups = $this->props($this->admin, ['group' => 'project', 'then' => 'resource'])['groups'];

        $this->assertSame([['Acme', 90], ['Globex', 45]], collect($groups)->map(fn ($group) => [$group['label'], $group['total']])->all());
        $this->assertArrayNotHasKey('children', $groups[0]);
    }

    public function test_the_filters_narrow_the_results()
    {
        $sub = Project::factory()->subProjectOf($this->acme)->create();
        $this->entry($this->john, $this->acme, '2026-10-05', 60);
        $this->entry($this->john, $sub, '2026-10-06', 120, ['activity_id' => $this->design->getKey(), 'billable' => false]);
        $this->entry($this->mary, $this->globex, '2026-10-07', 30);

        $total = fn (array $query) => $this->props($this->admin, $query)['summary']['total'];

        $this->assertSame(180, $total(['project' => $this->acme->getKey()]));
        $this->assertSame(120, $total(['project' => $this->acme->getKey(), 'sub_project' => $sub->getKey()]));
        $this->assertSame(120, $total(['activity' => $this->design->getKey()]));
        $this->assertSame(90, $total(['billing' => 'billable']));
        $this->assertSame(120, $total(['billing' => 'non_billable']));
        $this->assertSame(30, $total(['person' => $this->mary->getKey()]));
        $this->assertSame(0, $total(['person' => $this->mary->getKey(), 'project' => $this->acme->getKey()]));
    }

    public function test_the_approval_filter_follows_the_persons_month()
    {
        $this->entry($this->john, $this->acme, '2026-09-10', 60);
        $this->entry($this->mary, $this->globex, '2026-09-10', 120);
        $this->entry($this->john, $this->acme, '2026-10-10', 30);
        MonthApproval::create(['user_id' => $this->john->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->admin->getKey(), 'approved_at' => now()]);

        $total = fn (string $approval) => $this->props($this->admin, ['from' => '2026-09-01', 'to' => '2026-10-31', 'approval' => $approval])['summary']['total'];

        $this->assertSame(60, $total('approved'));
        $this->assertSame(150, $total('not_approved'));
        $this->assertSame(210, $total('all'));
    }

    public function test_inactive_and_system_projects_are_marked_and_only_appear_with_time()
    {
        $inactive = Project::factory()->inactive()->withPeople([$this->john])->create(['name' => 'Initech']);
        $this->entry($this->john, $inactive, '2026-10-05', 60);
        $this->entry($this->john, Project::internal(), '2026-10-05', 480);

        $groups = collect($this->props($this->admin)['groups'])->keyBy('label');

        $this->assertSame('Inactive', $groups['Initech']['badge']);
        $this->assertSame('System', $groups['Internal']['badge']);
        $this->assertNull(collect($this->props($this->admin, ['from' => '2026-08-01', 'to' => '2026-08-31'])['groups'])->firstWhere('label', 'Initech'));
    }

    public function test_the_details_list_the_entries_oldest_first_with_approval_status_and_pages_of_fifty()
    {
        $sub = Project::factory()->subProjectOf($this->acme)->create(['name' => 'Phase 1']);
        $this->entry($this->john, $sub, '2026-09-02', 90, ['notes' => 'Fixes', 'activity_id' => $this->design->getKey(), 'billable' => false]);
        MonthApproval::create(['user_id' => $this->john->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->admin->getKey(), 'approved_at' => now()]);
        $this->entry($this->john, $this->acme, '2026-10-01', 60);

        $details = $this->props($this->admin, ['details' => 1, 'from' => '2026-09-01', 'to' => '2026-10-31'])['details'];

        $this->assertSame(2, $details['total']);
        $this->assertSame([
            'date' => '2 Sep 2026', 'person' => 'John Smith', 'project' => 'Acme', 'subProject' => 'Phase 1',
            'activity' => 'Design', 'billable' => false, 'approved' => true, 'minutes' => 90, 'notes' => 'Fixes',
        ], collect($details['rows'][0])->except('id')->all());
        $this->assertFalse($details['rows'][1]['approved']);
        $this->assertNull($details['rows'][1]['subProject']);

        TimeEntry::factory()->count(60)->create(['user_id' => $this->john->getKey(), 'project_id' => $this->acme->getKey(), 'activity_id' => $this->development->getKey(), 'date' => '2026-10-12']);

        $page = $this->props($this->admin, ['details' => 1])['details'];
        $this->assertCount(50, $page['rows']);
        $this->assertSame(61, $page['total']);
        $this->assertNotNull($page['nextUrl']);
    }

    public function test_entries_of_deleted_people_and_projects_still_count()
    {
        $this->entry($this->mary, $this->globex, '2026-10-05', 60);
        $this->globex->delete();
        $this->mary->delete();

        $props = $this->props($this->admin, ['group' => 'resource']);

        $this->assertSame(60, $props['summary']['total']);
        $this->assertSame('Mary Jones', $props['groups'][0]['label']);
    }

    public function test_the_calendar_view_shows_hours_per_day_the_month_total_and_the_days_entries()
    {
        $this->entry($this->john, $this->acme, '2026-10-05', 90);
        $this->entry($this->mary, $this->globex, '2026-10-05', 30, ['billable' => false]);
        $this->entry($this->john, $this->acme, '2026-10-19', 60);
        $this->entry($this->john, $this->acme, '2026-09-30', 600);

        $props = $this->props($this->admin, ['view' => 'calendar', 'day' => '2026-10-05']);
        $days = collect($props['calendar']['weeks'])->flatten(1)->keyBy('date');

        $this->assertSame('October 2026', $props['calendar']['label']);
        $this->assertSame(180, $props['calendar']['total']);
        $this->assertSame(150, $props['calendar']['billable']);
        $this->assertSame([120, 90], [$days['2026-10-05']['total'], $days['2026-10-05']['billable']]);
        $this->assertSame(60, $days['2026-10-19']['total']);
        $this->assertSame(0, $days['2026-10-06']['total']);
        $this->assertFalse($days['2026-09-28']['inMonth']);
        $this->assertSame('2026-10-05', $props['calendar']['selected']);
        $this->assertSame(2, $props['details']['total']);
        $this->assertNull($props['calendar']['next']);
        $this->assertNull($props['calendar']['previous']);
    }

    public function test_the_calendar_leaves_days_outside_the_period_empty_and_moves_through_the_range()
    {
        $this->entry($this->john, $this->acme, '2026-09-20', 60);
        $this->entry($this->john, $this->acme, '2026-10-20', 120);

        $props = $this->props($this->admin, ['view' => 'calendar', 'from' => '2026-09-15', 'to' => '2026-10-25', 'day' => '2026-10-01']);
        $days = collect($props['calendar']['weeks'])->flatten(1)->keyBy('date');

        $this->assertSame('2026-09-01', $props['calendar']['previous']);
        $this->assertNull($props['calendar']['next']);
        $this->assertSame(120, $props['calendar']['total']);
        $this->assertSame(0, $days['2026-10-26']['total'] ?? 0);

        $september = $this->props($this->admin, ['view' => 'calendar', 'from' => '2026-09-15', 'to' => '2026-10-25', 'day' => '2026-09-20']);
        $septemberDays = collect($september['calendar']['weeks'])->flatten(1)->keyBy('date');

        $this->assertFalse($septemberDays['2026-09-10']['inRange']);
        $this->assertTrue($septemberDays['2026-09-20']['inRange']);
        $this->assertSame('2026-10-01', $september['calendar']['next']);
        $this->assertNull($september['calendar']['previous']);
    }

    public function test_an_empty_result_is_an_empty_list()
    {
        $props = $this->props($this->admin);

        $this->assertSame([], $props['groups']);
        $this->assertEquals(['total' => 0, 'billable' => 0, 'nonBillable' => 0, 'entries' => 0], $props['summary']);
    }
}
