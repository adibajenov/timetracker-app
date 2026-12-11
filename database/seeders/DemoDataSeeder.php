<?php

namespace Database\Seeders;

use App\Enums\Billability;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demo people, projects and three months of time, so every page has something to show.
 *
 * Everyone signs in with the password "pass". The first person of each role has a plain
 * address (owner@, admin@, manager@, user@timetracker.test); the others are numbered
 * (admin2@, manager2@, user2@ and so on). Being a Manager is not a role: it is the Manager flag
 * on a project assignment. Running the seeder again leaves existing data alone, and the
 * random choices are fixed so the same demo looks the same every time.
 */
class DemoDataSeeder extends Seeder
{
    /**
     * The activities used on the demo projects (all part of the starting catalogue).
     *
     * @var array<string, list<string>>
     */
    private const PROJECTS = [
        'Website Redesign' => ['Design', 'Development', 'Testing (QA)', 'Project Management', 'Communications', 'Estimations', 'Presales'],
        'Mobile App' => ['Design', 'Development', 'Testing (QA)', 'Project Management', 'Communications'],
        'Customer Portal' => ['Development', 'Testing (QA)', 'Project Management', 'Estimations', 'Onboarding', 'Communications', 'Business Development', 'Presales'],
        'ERP Integration' => ['Development', 'Testing (QA)', 'Project Management', 'Operations/Reporting', 'Communications', 'Estimations', 'Business Development'],
        'Data Migration' => ['Development', 'Testing (QA)', 'Operations/Reporting', 'Project Management', 'Onboarding'],
    ];

    /**
     * Sub-projects of the built-in Internal project, for non-client time.
     *
     * @var list<string>
     */
    private const INTERNAL_SUB_PROJECTS = ['Training', 'Company Events', 'Team Meetings', 'Knowledge Sharing'];

    /**
     * Demo activities enabled on Internal (Legal Holiday is always on).
     *
     * @var list<string>
     */
    private const INTERNAL_ACTIVITIES = ['Communications', 'Onboarding', 'Operations/Reporting'];

    private Randomizer $random;

    public function run(): void
    {
        $this->random = new Randomizer(new Mt19937(2026));

        $people = $this->people();
        $projects = $this->projects();

        $this->assign($people, $projects);
        $this->internalSubProjects();
        $this->timeEntries($people);
    }

    /**
     * One Owner, two Admins, three people who will manage projects and ten Users.
     *
     * @return array<string, User>
     */
    private function people(): array
    {
        $definitions = [
            'owner' => ['Olivia Carter', 'owner@timetracker.test', UserRole::Owner],
            'daniel' => ['Daniel Moore', 'admin@timetracker.test', UserRole::Admin],
            'sofia' => ['Sofia Rossi', 'admin2@timetracker.test', UserRole::Admin],
            'manager1' => ['Manager1', 'manager@timetracker.test', UserRole::User],
            'manager2' => ['Manager2', 'manager2@timetracker.test', UserRole::User],
            'manager3' => ['Manager3', 'manager3@timetracker.test', UserRole::User],
            'marco' => ['Marco Bianchi', 'marco.bianchi@timetracker.test', UserRole::User],
        ];

        foreach (range(1, 9) as $number) {
            $definitions["user{$number}"] = ["User{$number}", $number === 1 ? 'user@timetracker.test' : "user{$number}@timetracker.test", UserRole::User];
        }

        $people = [];

        foreach ($definitions as $key => [$name, $email, $role]) {
            $person = User::firstOrNew(['email' => $email]);
            $person->forceFill(['name' => $name, 'password' => 'pass', 'role' => $role])->save();

            $people[$key] = $person;
        }

        return $people;
    }

    /**
     * Five projects, each with the activities it uses (some activities are on several projects).
     *
     * @return array<string, Project>
     */
    private function projects(): array
    {
        $projects = [];

        foreach (self::PROJECTS as $name => $activities) {
            $project = Project::firstOrCreate(['name' => $name]);
            $project->activities()->syncWithoutDetaching(Activity::whereIn('name', $activities)->pluck('id')->all());

            $projects[$name] = $project;
        }

        return $projects;
    }

    /**
     * Who is on which project. Everyone is on Internal (the User model does that when people are
     * created, but model events are switched off while seeding).
     *
     * @param  array<string, User>  $people
     * @param  array<string, Project>  $projects
     */
    private function assign(array $people, array $projects): void
    {
        [$website, $mobile, $portal, $erp, $migration] = array_values($projects);

        $managers = [
            [$website, 'manager1'], [$mobile, 'manager1'],
            [$portal, 'manager2'], [$erp, 'manager2'],
            [$migration, 'manager3'],
        ];

        foreach ($managers as [$project, $key]) {
            $project->people()->syncWithoutDetaching([$people[$key]->getKey() => ['is_manager' => true]]);
        }

        $members = [
            'daniel' => [$website, $portal],
            'sofia' => [$mobile, $erp],
            'manager3' => [$mobile],
            'marco' => [$website, $mobile, $portal],
        ];

        foreach (range(1, 9) as $number) {
            $members["user{$number}"] = [$projects[array_keys($projects)[$number % 5]], $projects[array_keys($projects)[($number + 1) % 5]]];
        }

        foreach ($members as $key => $memberOf) {
            foreach ($memberOf as $project) {
                $project->people()->syncWithoutDetaching([$people[$key]->getKey() => ['is_manager' => false]]);
            }
        }

        Project::internal()->people()->syncWithoutDetaching(
            User::pluck('id')->mapWithKeys(fn ($id) => [$id => ['is_manager' => false]])->all(),
        );
    }

    /**
     * The Internal sub-projects, with a few of the demo activities enabled on Internal so time can
     * be logged on them (running the seeder again adds nothing twice).
     */
    private function internalSubProjects(): void
    {
        $internal = Project::internal();
        $internal->activities()->syncWithoutDetaching(Activity::whereIn('name', self::INTERNAL_ACTIVITIES)->pluck('id')->all());

        foreach (self::INTERNAL_SUB_PROJECTS as $name) {
            $internal->subProjects()->firstOrCreate(['name' => $name]);
        }
    }

    /**
     * Time for everyone except the Owner over the current and the two months before it. Most people
     * log one or two activities on five random weekdays a month; Marco Bianchi has a full schedule
     * of eight hours on every weekday.
     *
     * @param  array<string, User>  $people
     */
    private function timeEntries(array $people): void
    {
        $today = now()->startOfDay()->toImmutable();
        $start = $today->startOfMonth()->subMonthsNoOverflow(2);

        foreach ($people as $key => $person) {
            if ($key === 'owner' || TimeEntry::where('user_id', $person->getKey())->exists()) {
                continue;
            }

            $choices = $this->projectsAndActivities($person);

            if ($choices === []) {
                continue;
            }

            if ($key === 'marco') {
                $this->fullSchedule($person, [...$choices, ...$this->internalChoices()], $start, $today);

                continue;
            }

            for ($month = $start; $month->lte($today); $month = $month->addMonthNoOverflow()) {
                $this->fiveDays($person, $choices, $month, $today);
            }
        }
    }

    /**
     * The projects (other than Internal) a person is on, with the activities enabled on each.
     *
     * @return list<array{project: Project, activities: list<Activity>}>
     */
    private function projectsAndActivities(User $person): array
    {
        return $person->projects()
            ->whereNull('parent_id')
            ->where('is_system', false)
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project) => ['project' => $project, 'activities' => $project->activities()->orderBy('name')->get()->all()])
            ->filter(fn (array $choice) => $choice['activities'] !== [])
            ->values()
            ->all();
    }

    /**
     * The Internal sub-projects with the ordinary activities enabled on Internal (Legal Holiday,
     * the system activity, is left out).
     *
     * @return list<array{project: Project, activities: list<Activity>}>
     */
    private function internalChoices(): array
    {
        $internal = Project::internal();
        $activities = $internal->enabledActivities()->where('is_system', false)->orderBy('name')->get()->all();

        if ($activities === []) {
            return [];
        }

        return $internal->subProjects()->get()
            ->map(fn (Project $sub) => ['project' => $sub, 'activities' => $activities])
            ->all();
    }

    /**
     * One or two entries on each of five random weekdays of the month (as many as there are so far
     * in the current month).
     *
     * @param  list<array{project: Project, activities: list<Activity>}>  $choices
     */
    private function fiveDays(User $person, array $choices, CarbonImmutable $month, CarbonImmutable $today): void
    {
        $weekdays = $this->weekdays($month, $month->endOfMonth()->startOfDay()->min($today));

        if ($weekdays === []) {
            return;
        }

        $days = $this->random->pickArrayKeys($weekdays, min(5, count($weekdays)));
        sort($days);

        foreach ($days as $index) {
            $date = $weekdays[$index];

            if ($this->random->getInt(0, 1) === 0) {
                $this->entry($person, $date, $this->pick($choices), $this->random->getInt(12, 16) * 30);

                continue;
            }

            $first = $this->random->getInt(6, 10) * 30;

            $this->entry($person, $date, $this->pick($choices), $first);
            $this->entry($person, $date, $this->pick($choices), $this->random->getInt(4, intdiv(min(240, 480 - $first), 30)) * 30);
        }
    }

    /**
     * Eight hours on every weekday from the start of the window until today: one entry, or a
     * five hour and a three hour entry on different activities.
     *
     * @param  list<array{project: Project, activities: list<Activity>}>  $choices
     */
    private function fullSchedule(User $person, array $choices, CarbonImmutable $start, CarbonImmutable $today): void
    {
        foreach ($this->weekdays($start, $today) as $date) {
            if ($this->random->getInt(1, 10) <= 6) {
                $this->entry($person, $date, $this->pick($choices), 480);

                continue;
            }

            $this->entry($person, $date, $this->pick($choices), 300);
            $this->entry($person, $date, $this->pick($choices), 180);
        }
    }

    /**
     * @param  array{project: Project, activities: list<Activity>}  $choice
     */
    private function entry(User $person, CarbonImmutable $date, array $choice, int $minutes): void
    {
        $activity = $choice['activities'][$this->random->getInt(0, count($choice['activities']) - 1)];

        TimeEntry::create([
            'user_id' => $person->getKey(),
            'project_id' => $choice['project']->getKey(),
            'activity_id' => $activity->getKey(),
            'date' => $date->toDateString(),
            'duration_minutes' => $minutes,
            'billable' => $activity->default_billability !== Billability::NonBillable,
            'created_by' => $person->getKey(),
            'updated_by' => $person->getKey(),
        ]);
    }

    /**
     * @param  list<array{project: Project, activities: list<Activity>}>  $choices
     * @return array{project: Project, activities: list<Activity>}
     */
    private function pick(array $choices): array
    {
        return $choices[$this->random->getInt(0, count($choices) - 1)];
    }

    /**
     * Monday to Friday between two dates, inclusive.
     *
     * @return list<CarbonImmutable>
     */
    private function weekdays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            if ($day->isWeekday()) {
                $days[] = $day;
            }
        }

        return $days;
    }
}
