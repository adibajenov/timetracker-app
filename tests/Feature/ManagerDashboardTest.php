<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ManagerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $ann;

    private User $cara;

    private User $bob;

    private Project $mine;

    private Project $mineSub;

    private Project $empty;

    private Project $other;

    private Activity $development;

    private Activity $design;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->manager = User::factory()->create(['name' => 'Max Manager']);
        $this->ann = User::factory()->create(['name' => 'Ann Active']);
        $this->cara = User::factory()->create(['name' => 'Cara Elsewhere']);
        $this->bob = User::factory()->create(['name' => 'Bob Other']);

        $this->mine = Project::factory()->withPeople([$this->ann, $this->cara], [$this->manager])->create(['name' => 'Mine']);
        $this->mineSub = Project::factory()->subProjectOf($this->mine)->create(['name' => 'Phase 1']);
        $this->empty = Project::factory()->withPeople([], [$this->manager])->create(['name' => 'Empty']);
        $this->other = Project::factory()->withPeople([$this->manager, $this->cara, $this->bob])->create(['name' => 'Other']);

        $this->development = Activity::factory()->create(['name' => 'Development']);
        $this->design = Activity::factory()->create(['name' => 'Design']);
    }

    private function log(User $user, string $date, int $minutes, Project $project, ?Activity $activity = null, bool $billable = true): void
    {
        TimeEntry::factory()->create([
            'user_id' => $user->getKey(), 'project_id' => $project->getKey(), 'activity_id' => ($activity ?? $this->development)->getKey(),
            'date' => $date, 'duration_minutes' => $minutes, 'billable' => $billable,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function manager(?User $actor = null, array $query = []): array
    {
        $captured = null;

        $this->actingAs($actor ?? $this->manager)->get(route('dashboard', ['tab' => 'my-projects'] + $query))
            ->assertInertia(function (Assert $page) use (&$captured) {
                $captured = $page->toArray()['props']['manager'] ?? null;

                return $page;
            });

        return $captured ?? [];
    }

    public function test_only_time_on_managed_projects_is_counted_and_sub_projects_roll_up()
    {
        $this->log($this->ann, '2026-10-05', 480, $this->mineSub, $this->development);
        $this->log($this->ann, '2026-10-06', 120, $this->mine, $this->design, false);
        $this->log($this->ann, '2026-09-10', 600, $this->mine);
        $this->log($this->manager, '2026-10-07', 300, $this->other); // own time elsewhere
        $this->log($this->bob, '2026-10-08', 600, $this->other); // someone else's project

        $data = $this->manager();

        $this->assertSame(600, $data['cards']['totalMinutes']);
        $this->assertSame(600, $data['cards']['previousTotalMinutes']);
        $this->assertSame(80, $data['cards']['billablePercent']);
        $this->assertSame(100, $data['cards']['previousBillablePercent']);
        $this->assertSame(1, $data['cards']['peopleLogging']);
        $this->assertSame(3, $data['cards']['peopleTotal']); // Ann, Cara and the Manager

        $this->assertSame(['Mine', 'Empty'], array_column($data['projects'], 'name'));
        $this->assertSame([600, 0], array_column($data['projects'], 'minutes'));
        $this->assertSame([480, 0], array_column($data['projects'], 'billableMinutes'));
        $this->assertSame([2, 0], array_column($data['projects'], 'people'));

        $this->assertSame(['Development', 'Design'], array_column($data['activities'], 'name'));
        $this->assertSame(600, $data['trend'][5]['minutes']);
        $this->assertSame(600, $data['trend'][4]['minutes']);
    }

    public function test_the_approval_queue_is_the_people_the_manager_may_approve_for_the_previous_month()
    {
        $approval = $this->manager()['approval'];

        $this->assertSame('2026-09', $approval['month']);
        $this->assertSame(3, $approval['total']);
        $this->assertSame(3, $approval['waiting']);
        $this->assertNotContains('Bob Other', array_column($approval['waitingPeople'], 'name'));
        $this->assertCount(3, $approval['people']);
        $this->assertSame([false, false, false], array_column($approval['people'], 'approved'));
        $this->assertNotContains('Bob Other', array_column($approval['people'], 'name'));
    }

    public function test_missing_time_is_judged_on_all_of_a_persons_time_and_shows_only_counts()
    {
        // 14 to 27 October has 10 weekdays. Cara logged on all of them, but on the other project.
        foreach (['14', '15', '16', '17', '20', '21', '22', '23', '24', '27'] as $day) {
            $this->log($this->cara, "2026-10-$day", 60, $this->other);
            $this->log($this->manager, "2026-10-$day", 60, $this->other);
        }
        $this->log($this->ann, '2026-10-14', 60, $this->mine);

        $missing = $this->manager()['attention']['missingTime'];

        $this->assertSame([['id' => $this->ann->getKey(), 'name' => 'Ann Active', 'days' => 9, 'firstDate' => '2026-10-15']], $missing);
    }

    public function test_edits_and_project_exceptions_are_limited_to_the_managed_projects()
    {
        $row = ['user_id' => $this->ann->getKey(), 'editor_id' => $this->manager->getKey(), 'action' => 'created', 'before' => null, 'after' => json_encode(['x' => 1]), 'changed_on' => '2026-09-20'];

        DB::table('previous_month_changes')->insert([
            $row + ['project_id' => $this->mineSub->getKey(), 'created_at' => '2026-10-20', 'updated_at' => '2026-10-20'],
            $row + ['project_id' => $this->mine->getKey(), 'created_at' => '2026-08-01', 'updated_at' => '2026-08-01'],
            $row + ['project_id' => $this->other->getKey(), 'created_at' => '2026-10-20', 'updated_at' => '2026-10-20'],
        ]);
        $this->log($this->ann, '2026-10-20', 60, $this->mine);

        $attention = $this->manager()['attention'];

        $this->assertSame(1, $attention['editedEndedMonths']);
        $this->assertSame(['Empty'], array_column($attention['projectsWithoutPeople'], 'name'));
        $this->assertSame(['Empty'], array_column($attention['quietProjects'], 'name'));
    }

    public function test_the_tab_is_only_for_managers_and_ignored_for_everyone_else()
    {
        $this->actingAs($this->manager)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'my-time')->where('canAdminister', false)->has('panel')->missing('manager'));

        $this->actingAs($this->manager)->get(route('dashboard', ['tab' => 'my-projects']))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'my-projects')->has('manager.cards')->has('month')->missing('panel')->missing('overview'));

        foreach ([$this->ann, User::factory()->withRole(UserRole::Owner)->create()] as $actor) {
            $this->actingAs($actor)->get(route('dashboard', ['tab' => 'my-projects']))
                ->assertInertia(fn (Assert $page) => $page->missing('manager')->missing('tab'));
        }
    }

    public function test_an_admin_who_manages_a_project_keeps_the_admin_tabs()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->manager($this->mine)->create();

        $this->actingAs($admin)->get(route('dashboard', ['tab' => 'my-projects']))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'my-time')->where('canAdminister', true)->missing('manager'));
    }

    public function test_a_person_who_stops_managing_loses_the_tab()
    {
        DB::table('project_user')->where('user_id', $this->manager->getKey())->update(['is_manager' => false]);

        $this->actingAs($this->manager)->get(route('dashboard', ['tab' => 'my-projects']))
            ->assertInertia(fn (Assert $page) => $page->missing('tab')->missing('manager'));
    }

    public function test_month_navigation_works_and_future_months_are_rejected()
    {
        $this->log($this->ann, '2026-09-10', 600, $this->mine);

        $this->assertSame(600, $this->manager(query: ['month' => '2026-09'])['cards']['totalMinutes']);

        $this->actingAs($this->manager)->get(route('dashboard', ['tab' => 'my-projects', 'month' => '2026-11']))->assertSessionHasErrors('month');
    }
}
