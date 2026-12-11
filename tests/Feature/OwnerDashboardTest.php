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

class OwnerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $ann;

    private User $bob;

    private Project $acme;

    private Project $acmeSub;

    private Project $internal;

    private Activity $development;

    private Activity $vacation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->owner = User::factory()->withRole(UserRole::Owner)->create();
        $this->ann = User::factory()->create(['name' => 'Ann Active']);
        $this->bob = User::factory()->create(['name' => 'Bob Busy']);
        $this->internal = Project::internal();
        $this->acme = Project::factory()->withPeople([$this->ann, $this->bob])->create(['name' => 'Acme']);
        $this->acmeSub = Project::factory()->subProjectOf($this->acme)->create(['name' => 'Phase 1']);
        $this->development = Activity::factory()->create(['name' => 'Development']);
        $this->vacation = Activity::factory()->create(['name' => 'Vacation']);
    }

    private function log(User $user, string $date, int $minutes, Project $project, Activity $activity, bool $billable = true): void
    {
        TimeEntry::factory()->create([
            'user_id' => $user->getKey(), 'project_id' => $project->getKey(), 'activity_id' => $activity->getKey(),
            'date' => $date, 'duration_minutes' => $minutes, 'billable' => $billable,
        ]);
    }

    private function overview(?User $actor = null, array $query = []): array
    {
        $actor ??= $this->owner;
        $captured = null;

        $this->actingAs($actor)->get(route('dashboard', $query))
            ->assertInertia(function (Assert $page) use (&$captured) {
                $captured = $page->toArray()['props']['overview'] ?? null;

                return $page;
            });

        return $captured ?? [];
    }

    public function test_the_numbers_for_the_month_are_rolled_up_and_correct()
    {
        // September: 10 h billable on Acme sub-project. October: Acme 8 h billable (sub) + 2 h on Acme itself
        // non-billable, Internal vacation 4 h non-billable. The Owner's own time does not exist.
        $this->log($this->ann, '2026-09-10', 600, $this->acmeSub, $this->development);
        $this->log($this->ann, '2026-10-05', 480, $this->acmeSub, $this->development);
        $this->log($this->bob, '2026-10-06', 120, $this->acme, $this->development, false);
        $this->log($this->bob, '2026-10-07', 240, $this->internal, $this->vacation, false);

        $overview = $this->overview();

        $this->assertSame(840, $overview['cards']['totalMinutes']);
        $this->assertSame(600, $overview['cards']['previousTotalMinutes']);
        $this->assertSame(57, $overview['cards']['billablePercent']);
        $this->assertSame(100, $overview['cards']['previousBillablePercent']);
        $this->assertSame(2, $overview['cards']['peopleLogging']);
        $this->assertSame(2, $overview['cards']['peopleTotal']);

        // 2 people x 20 weekdays (1-28 October) x 8 h = 19200 min; 840 logged.
        $this->assertSame((int) round(840 / 19200 * 100), $overview['cards']['utilizationPercent']);

        $this->assertSame(['Acme', 'Internal'], array_column($overview['projects'], 'name'));
        $this->assertSame([600, 240], array_column($overview['projects'], 'minutes'));
        $this->assertSame([480, 0], array_column($overview['projects'], 'billableMinutes'));

        $this->assertSame(['Development', 'Vacation'], array_column($overview['activities'], 'name'));

        $this->assertSame(240, $overview['nonClient']['minutes']);
        $this->assertSame(29, $overview['nonClient']['share']);
        $this->assertSame([['name' => 'Vacation', 'minutes' => 240]], $overview['nonClient']['activities']);

        $this->assertCount(6, $overview['trend']);
        $this->assertSame('2026-10', $overview['trend'][5]['month']);
        $this->assertSame(840, $overview['trend'][5]['minutes']);
        $this->assertSame(600, $overview['trend'][4]['minutes']);
    }

    public function test_the_approval_card_lists_waiting_people_first_then_approved_ones_and_leaves_admins_out()
    {
        User::factory()->withRole(UserRole::Admin)->create(['name' => 'Aaron Admin']);
        MonthApproval::create(['user_id' => $this->ann->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->owner->getKey(), 'approved_at' => now()]);

        $people = $this->overview()['approval']['people'];

        $this->assertSame([
            ['id' => $this->bob->getKey(), 'name' => 'Bob Busy', 'approved' => false],
            ['id' => $this->ann->getKey(), 'name' => 'Ann Active', 'approved' => true],
        ], $people);
    }

    public function test_the_approval_card_lists_at_most_eight_people()
    {
        User::factory()->count(10)->create();

        $approval = $this->overview()['approval'];

        $this->assertCount(8, $approval['people']);
        $this->assertSame(12, $approval['total']);
    }

    public function test_approval_progress_uses_the_previous_month_and_lists_people_still_waiting()
    {
        MonthApproval::create(['user_id' => $this->ann->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->owner->getKey(), 'approved_at' => now()]);

        $approval = $this->overview()['approval'];

        $this->assertSame('2026-09', $approval['month']);
        $this->assertSame(1, $approval['approved']);
        $this->assertSame(2, $approval['total']);
        $this->assertSame(1, $approval['waiting']);
        $this->assertSame([['id' => $this->bob->getKey(), 'name' => 'Bob Busy']], $approval['waitingPeople']);
    }

    public function test_admins_are_not_in_the_missing_time_or_approval_lists_even_when_they_manage_a_project()
    {
        $plain = User::factory()->withRole(UserRole::Admin)->manager($this->acme)->create(['name' => 'Pat Plain Admin', 'created_at' => '2026-01-01']);

        $overview = $this->overview();

        $this->assertNotContains('Pat Plain Admin', array_column($overview['attention']['missingTime'], 'name'));
        $this->assertNotContains('Pat Plain Admin', array_column($overview['approval']['waitingPeople'], 'name'));
        $this->assertNotContains($plain->getKey(), array_column($overview['approval']['waitingPeople'], 'id'));
    }

    public function test_attention_lists_exceptions_only()
    {
        // Bob logged on enough days; Ann logged nothing recently. A 10 h day is above the 9 h limit.
        for ($day = 14; $day <= 27; $day++) {
            $date = sprintf('2026-10-%02d', $day);
            $this->log($this->bob, $date, 480, $this->acme, $this->development);
        }
        $this->log($this->bob, '2026-10-02', 600, $this->acme, $this->development);
        $inactive = Project::factory()->inactive()->withPeople([$this->bob])->create(['name' => 'Old']);
        $this->log($this->bob, '2026-10-03', 60, $inactive, $this->development);

        $attention = $this->overview()['attention'];

        $this->assertSame(['Ann Active'], array_column($attention['missingTime'], 'name'));
        $this->assertSame('2026-10-14', $attention['missingTime'][0]['firstDate']);
        $this->assertSame(1, $attention['daysOverLimit']);
        $this->assertSame(8, $attention['overLimitHours']);
        $this->assertSame(['Old'], array_column($attention['inactiveProjects'], 'name'));
        $this->assertArrayNotHasKey('ranking', $attention);
    }

    public function test_month_navigation_and_future_months()
    {
        $this->log($this->ann, '2026-09-10', 600, $this->acmeSub, $this->development);

        $this->assertSame(600, $this->overview(query: ['month' => '2026-09'])['cards']['totalMinutes']);

        $this->actingAs($this->owner)->get(route('dashboard', ['month' => '2026-11']))->assertSessionHasErrors('month');
    }

    public function test_the_owner_and_deleted_people_are_not_counted_in_the_people_totals()
    {
        User::factory()->create()->delete();

        $this->assertSame(2, $this->overview()['cards']['peopleTotal']);
    }

    public function test_nobody_but_the_owner_receives_the_overview()
    {
        $this->log($this->ann, '2026-10-05', 480, $this->acmeSub, $this->development);

        $admin = User::factory()->withRole(UserRole::Admin)->manager($this->acme)->create();
        $manager = User::factory()->manager($this->acme)->create();

        foreach ([$admin, $manager, $this->ann] as $actor) {
            $this->actingAs($actor)->get(route('dashboard', ['month' => '2026-09']))
                ->assertInertia(fn (Assert $page) => $page->where('tracksTime', true)->missing('overview')->missing('month'));
        }
    }
}
