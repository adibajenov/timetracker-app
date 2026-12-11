<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-18 10:00:00');
    }

    public function test_it_creates_the_demo_people_with_the_demo_password()
    {
        $this->seed();

        $this->assertSame(16, User::count());
        $this->assertSame(['Olivia Carter'], User::where('role', UserRole::Owner)->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Daniel Moore', 'Sofia Rossi'], User::where('role', UserRole::Admin)->pluck('name')->all());
        $this->assertSame(13, User::where('role', UserRole::User)->count());

        $users = User::where('role', UserRole::User)->pluck('name')->all();

        foreach (['Marco Bianchi', 'Manager1', 'Manager2', 'Manager3', ...array_map(fn ($number) => "User{$number}", range(1, 9))] as $name) {
            $this->assertContains($name, $users);
        }

        $this->assertSame(3, User::whereHas('managedProjects')->count());

        foreach (User::all() as $person) {
            $this->assertTrue(Hash::check('pass', $person->password), $person->name);
        }
    }

    public function test_the_first_person_of_each_role_keeps_a_plain_address()
    {
        $this->seed();

        foreach ([
            'owner@timetracker.test' => 'Olivia Carter',
            'admin@timetracker.test' => 'Daniel Moore',
            'admin2@timetracker.test' => 'Sofia Rossi',
            'manager@timetracker.test' => 'Manager1',
            'user@timetracker.test' => 'User1',
            'marco.bianchi@timetracker.test' => 'Marco Bianchi',
        ] as $email => $name) {
            $this->assertSame($name, User::where('email', $email)->value('name'), $email);
        }
    }

    public function test_it_creates_five_projects_that_share_ten_activities()
    {
        $this->seed();

        $projects = Project::where('is_system', false)->whereNull('parent_id')->get();

        $this->assertCount(5, $projects);
        $this->assertSame(['Customer Portal', 'Data Migration', 'ERP Integration', 'Mobile App', 'Website Redesign'], $projects->pluck('name')->sort()->values()->all());

        foreach ($projects as $project) {
            $this->assertGreaterThanOrEqual(5, $project->activities()->count(), $project->name);
            $this->assertGreaterThan(0, $project->managers()->count(), $project->name);
        }

        $used = DB::table('activity_project')->pluck('activity_id')->unique();
        $this->assertCount(10, $used);
        $this->assertTrue(Activity::whereIn('id', $used)->where('is_active', true)->count() === 10);
        $this->assertCount(10, DB::table('activity_project')->select('activity_id')->groupBy('activity_id')->havingRaw('count(*) > 1')->get());
    }

    public function test_everyone_is_on_internal()
    {
        $this->seed();

        $this->assertSame(User::count(), Project::internal()->people()->count());
    }

    public function test_internal_has_sub_projects_and_reseeding_adds_no_duplicates()
    {
        $this->seed();
        $this->seed();

        $this->assertSame(
            ['Company Events', 'Knowledge Sharing', 'Team Meetings', 'Training'],
            Project::internal()->subProjects()->pluck('name')->sort()->values()->all(),
        );
    }

    public function test_marco_logs_some_of_his_time_on_internal_sub_projects()
    {
        $this->seed();

        $marco = User::where('name', 'Marco Bianchi')->firstOrFail();
        $subIds = Project::internal()->subProjects()->pluck('id');

        $onSubProjects = TimeEntry::where('user_id', $marco->getKey())->whereIn('project_id', $subIds)->count();

        $this->assertGreaterThan(0, $onSubProjects);
        $this->assertLessThan(TimeEntry::where('user_id', $marco->getKey())->count(), $onSubProjects);
        $this->assertSame(0, TimeEntry::where('user_id', '!=', $marco->getKey())->whereIn('project_id', $subIds)->count());
    }

    public function test_the_owner_has_no_time_and_everyone_else_has_some()
    {
        $this->seed();

        $this->assertSame(0, TimeEntry::where('user_id', User::where('role', UserRole::Owner)->value('id'))->count());

        foreach (User::where('role', '!=', UserRole::Owner)->get() as $person) {
            $this->assertGreaterThan(0, TimeEntry::where('user_id', $person->getKey())->count(), $person->name);
        }
    }

    public function test_most_people_log_one_or_two_entries_on_five_weekdays_a_month()
    {
        $this->seed();

        $marco = User::where('name', 'Marco Bianchi')->value('id');
        $owner = User::where('role', UserRole::Owner)->value('id');

        foreach (User::whereNotIn('id', [$marco, $owner])->get() as $person) {
            $entries = TimeEntry::where('user_id', $person->getKey())->get();
            $perMonth = $entries->groupBy(fn (TimeEntry $entry) => $entry->date->format('Y-m'));

            $this->assertSame(['2026-09', '2026-10', '2026-11'], $perMonth->keys()->sort()->values()->all(), $person->name);

            foreach ($perMonth as $month => $monthEntries) {
                $days = $monthEntries->groupBy(fn (TimeEntry $entry) => $entry->date->toDateString());

                $this->assertSame(5, $days->count(), "{$person->name} {$month}");

                foreach ($days as $date => $dayEntries) {
                    $this->assertTrue($dayEntries->count() <= 2, "{$person->name} {$date}");
                    $this->assertFalse($dayEntries->first()->date->isWeekend());
                    $this->assertTrue($dayEntries->sum('duration_minutes') <= 8 * 60, "{$person->name} {$date}");
                }
            }
        }
    }

    public function test_marco_bianchi_has_a_full_eight_hour_schedule_on_every_weekday_of_the_last_three_months()
    {
        $this->seed();

        $marco = User::where('name', 'Marco Bianchi')->firstOrFail();
        $perDay = TimeEntry::where('user_id', $marco->getKey())->get()
            ->groupBy(fn (TimeEntry $entry) => $entry->date->toDateString())
            ->map(fn ($entries) => $entries->sum('duration_minutes'));

        $expected = [];

        for ($day = now()->startOfMonth()->subMonthsNoOverflow(2)->startOfDay(); $day->lte(now()->startOfDay()); $day = $day->addDay()) {
            if ($day->isWeekday()) {
                $expected[] = $day->toDateString();
            }
        }

        $this->assertSame($expected, $perDay->keys()->sort()->values()->all());
        $this->assertTrue($perDay->every(fn (int $minutes) => $minutes === 480));
    }

    public function test_every_entry_uses_a_project_the_person_is_on_and_an_activity_enabled_there()
    {
        $this->seed();

        foreach (TimeEntry::with('user')->get() as $entry) {
            $projectId = Project::findOrFail($entry->project_id)->parent_id ?? $entry->project_id;

            $this->assertTrue($entry->user->projects()->whereKey($projectId)->exists(), "entry {$entry->id}");
            $this->assertTrue(DB::table('activity_project')->where('project_id', $projectId)->where('activity_id', $entry->activity_id)->exists(), "entry {$entry->id}");
            $this->assertSame($entry->user_id, $entry->created_by);
        }
    }

    public function test_billable_follows_the_activity()
    {
        $this->seed();

        $nonBillable = Activity::where('name', 'Presales')->value('id');

        $this->assertFalse(TimeEntry::where('activity_id', $nonBillable)->where('billable', true)->exists());
        $this->assertFalse(TimeEntry::where('activity_id', '!=', $nonBillable)->where('billable', false)->exists());
    }

    public function test_seeder_can_be_run_twice_without_duplicating_anything()
    {
        $this->seed();
        $counts = [User::count(), Project::count(), TimeEntry::count(), DB::table('project_user')->count(), DB::table('activity_project')->count()];

        $this->seed();

        $this->assertSame($counts, [User::count(), Project::count(), TimeEntry::count(), DB::table('project_user')->count(), DB::table('activity_project')->count()]);
    }

    public function test_the_same_demo_looks_the_same_every_time()
    {
        $this->seed();
        $first = TimeEntry::orderBy('user_id')->orderBy('date')->orderBy('id')->get(['user_id', 'project_id', 'activity_id', 'date', 'duration_minutes'])->toJson();

        TimeEntry::query()->delete();
        $this->seed();

        $this->assertSame($first, TimeEntry::orderBy('user_id')->orderBy('date')->orderBy('id')->get(['user_id', 'project_id', 'activity_id', 'date', 'duration_minutes'])->toJson());
    }

    public function test_seeded_users_can_log_in()
    {
        $this->seed();

        $this->post(route('login.store'), [
            'email' => 'admin@timetracker.test',
            'password' => 'pass',
        ]);

        $this->assertAuthenticated();
    }

    public function test_the_demo_people_are_not_created_in_production()
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('db:seed', ['--force' => true]);

        $this->assertSame(0, User::count());
        $this->assertSame(16, Activity::count());
    }
}
