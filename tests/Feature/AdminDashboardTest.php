<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\PreviousMonthChange;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ann;

    private Activity $development;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Ada Admin', 'created_at' => '2026-01-01']);
        $this->ann = User::factory()->create(['name' => 'Ann Active', 'created_at' => '2026-01-01']);
        $this->development = Activity::factory()->create(['name' => 'Development']);
    }

    /**
     * @return array<string, mixed>
     */
    private function admin(): array
    {
        $captured = null;

        $this->actingAs($this->admin)->get(route('dashboard', ['tab' => 'administration']))
            ->assertInertia(function (Assert $page) use (&$captured) {
                $captured = $page->toArray()['props']['admin'] ?? null;

                return $page;
            });

        return $captured ?? [];
    }

    private function log(User $user, string $date, Project $project): void
    {
        TimeEntry::factory()->create([
            'user_id' => $user->getKey(), 'project_id' => $project->getKey(), 'activity_id' => $this->development->getKey(),
            'date' => $date, 'duration_minutes' => 60,
        ]);
    }

    public function test_an_admin_who_manages_a_project_lands_on_the_personal_dashboard_with_the_tab_bar()
    {
        $managingAdmin = User::factory()->withRole(UserRole::Admin)->manager()->create();

        $this->actingAs($managingAdmin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'my-time')->where('tracksTime', true)
                ->has('panel')->has('totals')->missing('admin')->missing('overview'));
    }

    public function test_an_admin_who_manages_no_project_goes_straight_to_administration_without_a_my_time_tab()
    {
        foreach ([[], ['tab' => 'my-time'], ['tab' => 'administration']] as $query) {
            $this->actingAs($this->admin)->get(route('dashboard', $query))
                ->assertInertia(fn (Assert $page) => $page->where('tab', 'administration')->where('withTabs', false)
                    ->has('overview.cards')->has('admin.setupGaps')->missing('panel')->missing('totals'));
        }
    }

    public function test_an_admin_who_manages_a_project_keeps_both_tabs_on_administration()
    {
        $managingAdmin = User::factory()->withRole(UserRole::Admin)->manager()->create();

        $this->actingAs($managingAdmin)->get(route('dashboard', ['tab' => 'administration']))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'administration')->where('withTabs', true)->has('admin.setupGaps'));
    }

    public function test_the_administration_tab_has_company_figures_and_no_personal_panels()
    {
        $this->actingAs($this->admin)->get(route('dashboard', ['tab' => 'administration']))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'administration')
                ->has('overview.cards')->has('admin.setupGaps')->has('month')
                ->missing('panel')->missing('totals')->missing('recent'));
    }

    public function test_setup_gaps_are_found_and_system_and_inactive_items_are_ignored()
    {
        $managed = Project::factory()->withPeople([$this->ann], [User::factory()->create()])->create(['name' => 'Managed']);
        $noManager = Project::factory()->withPeople([$this->ann])->create(['name' => 'No Manager']);
        $empty = Project::factory()->create(['name' => 'Empty']);
        Project::factory()->inactive()->create(['name' => 'Retired']);
        Project::factory()->subProjectOf($noManager)->create(['name' => 'Sub']);

        // Managed has only old time, the others recent time.
        $this->log($this->ann, '2026-08-01', $managed);
        $this->log($this->ann, '2026-10-20', $noManager);
        $this->log($this->ann, '2026-10-21', Project::where('name', 'Sub')->first());

        Activity::factory()->create(['name' => 'Unused']);
        Activity::factory()->inactive()->create(['name' => 'Switched off']);
        $managed->activities()->attach($this->development->getKey());

        $gaps = $this->admin()['setupGaps'];

        $this->assertSame(['Empty', 'No Manager'], array_column($gaps['projectsWithoutManager']['items'], 'name'));
        $this->assertSame(['Empty'], array_column($gaps['projectsWithoutPeople']['items'], 'name'));
        $this->assertSame(['Ada Admin'], array_column($gaps['peopleWithoutProject']['items'], 'name'));
        $this->assertSame(['Empty', 'Managed'], array_column($gaps['quietProjects']['items'], 'name'));
        $this->assertSame(['Unused'], array_column($gaps['unusedActivities']['items'], 'name'));
        $this->assertSame(1, $gaps['unusedActivities']['count']);
        $this->assertNotContains(Project::internal()->name, array_column($gaps['quietProjects']['items'], 'name'));
    }

    public function test_the_owner_and_old_accounts_are_not_listed_as_new_people_or_unassigned()
    {
        User::factory()->withRole(UserRole::Owner)->create(['name' => 'Olive Owner']);
        User::factory()->create(['name' => 'New Nick']);

        $admin = $this->admin();

        $this->assertSame(['New Nick'], array_column($admin['newPeople']['items'], 'name'));
        $this->assertNotContains('Olive Owner', array_column($admin['setupGaps']['peopleWithoutProject']['items'], 'name'));
    }

    public function test_edited_ended_months_count_the_last_30_days_only()
    {
        $project = Project::factory()->create();
        $row = ['user_id' => $this->ann->getKey(), 'project_id' => $project->getKey(), 'editor_id' => $this->admin->getKey(), 'action' => 'created', 'before' => null, 'after' => json_encode(['x' => 1]), 'changed_on' => '2026-09-20'];

        DB::table('previous_month_changes')->insert([$row + ['created_at' => '2026-10-20', 'updated_at' => '2026-10-20'], $row + ['created_at' => '2026-08-01', 'updated_at' => '2026-08-01']]);

        $this->assertSame(1, $this->admin()['editedEndedMonths']);
        $this->assertSame(2, PreviousMonthChange::count());
    }

    public function test_system_health_reports_the_queue_and_test_mode()
    {
        Setting::put(Setting::TEST_MODE, '0');

        $health = $this->admin()['system'];
        $this->assertSame(0, $health['pendingJobs']);
        $this->assertFalse($health['queueWarning']);
        $this->assertFalse($health['testMode']);

        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->timestamp, 'created_at' => now()->subHour()->timestamp]);

        $health = $this->admin()['system'];
        $this->assertSame(1, $health['pendingJobs']);
        $this->assertSame(60, $health['oldestJobMinutes']);
        $this->assertTrue($health['queueWarning']);

        Setting::put(Setting::TEST_MODE, '1');
        $this->assertTrue($this->admin()['system']['testMode']);
    }

    public function test_the_administration_tab_no_longer_lists_recent_administration()
    {
        AuditLog::create(['actor_id' => $this->admin->getKey(), 'action' => AuditAction::SettingsChanged->value, 'subject_summary' => 'Change']);

        $this->assertArrayNotHasKey('recentAdmin', $this->admin());
    }

    public function test_month_navigation_keeps_working_on_the_administration_tab()
    {
        $this->actingAs($this->admin)->get(route('dashboard', ['tab' => 'administration', 'month' => '2026-09']))
            ->assertInertia(fn (Assert $page) => $page->where('month.value', '2026-09')->where('month.next', '2026-10'));

        $this->actingAs($this->admin)->get(route('dashboard', ['tab' => 'administration', 'month' => '2026-11']))->assertSessionHasErrors('month');
    }

    public function test_the_owner_sees_the_company_overview_with_the_admin_sections_and_ignores_the_tab()
    {
        $owner = User::factory()->withRole(UserRole::Owner)->create();

        $this->actingAs($owner)->get(route('dashboard', ['tab' => 'administration']))
            ->assertInertia(fn (Assert $page) => $page->where('tracksTime', false)->has('overview')->has('admin.setupGaps')->has('admin.system')->missing('tab'));
    }

    public function test_managers_and_users_never_receive_the_administration_data()
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get(route('dashboard', ['tab' => 'administration', 'month' => '2026-09']))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'my-time')->has('panel')
                ->missing('admin')->missing('overview')->missing('month')->missing('manager'));

        $this->actingAs($this->ann)->get(route('dashboard', ['tab' => 'administration', 'month' => '2026-09']))
            ->assertInertia(fn (Assert $page) => $page->where('tracksTime', true)->has('panel')
                ->missing('tab')->missing('admin')->missing('overview')->missing('month'));
    }
}
