<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\PreviousMonthChange;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use App\Notifications\PreviousMonthEdits;
use App\Services\PreviousMonthAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PreviousMonthAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private User $manager;

    private Project $project;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');
        Setting::put(Setting::TEST_MODE, '0');

        $this->member = User::factory()->create(['name' => 'John Smith']);
        $this->manager = User::factory()->create(['name' => 'Jane Manager']);
        $this->project = Project::factory()->withPeople([$this->member], [$this->manager])->create(['name' => 'Acme']);
        $this->activity = Activity::factory()->create(['name' => 'Development']);
        $this->project->activities()->attach($this->activity->getKey());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'date' => '2026-09-15',
            'project_id' => $this->project->getKey(),
            'activity_id' => $this->activity->getKey(),
            'hours' => 2,
            'minutes' => 0,
        ], $overrides);
    }

    private function admin(string $name = 'Ann Admin'): User
    {
        return User::factory()->withRole(UserRole::Admin)->create(['name' => $name]);
    }

    private function change(User $editor, ?User $person = null, ?Project $project = null, string $day = '2026-10-28'): PreviousMonthChange
    {
        return PreviousMonthChange::create([
            'user_id' => ($person ?? $this->member)->getKey(),
            'project_id' => ($project ?? $this->project)->getKey(),
            'editor_id' => $editor->getKey(),
            'action' => PreviousMonthChange::CREATED,
            'before' => null,
            'after' => ['date' => '2026-09-15', 'project' => 'Acme', 'activity' => 'Development', 'minutes' => 120, 'billable' => true, 'notes' => null],
            'changed_on' => $day,
        ]);
    }

    public function test_adding_editing_and_deleting_in_the_previous_month_is_remembered()
    {
        $this->actingAs($this->member)->post(route('timesheet.store'), $this->payload())->assertSessionHasNoErrors();
        $entry = TimeEntry::firstOrFail();
        $this->actingAs($this->member)->put(route('timesheet.update', $entry), $this->payload(['hours' => 3]))->assertSessionHasNoErrors();
        $this->actingAs($this->member)->delete(route('timesheet.destroy', $entry));

        $changes = PreviousMonthChange::orderBy('id')->get();

        $this->assertSame(['created', 'updated', 'deleted'], $changes->pluck('action')->all());
        $this->assertSame($this->project->getKey(), $changes[0]->project_id);
        $this->assertSame($this->member->getKey(), $changes[0]->editor_id);
        $this->assertNull($changes[0]->before);
        $this->assertSame(120, $changes[0]->after['minutes']);
        $this->assertSame(120, $changes[1]->before['minutes']);
        $this->assertSame(180, $changes[1]->after['minutes']);
        $this->assertNull($changes[2]->after);
        $this->assertSame('2026-10-28', $changes[0]->changed_on->toDateString());
    }

    public function test_changes_to_the_current_month_older_months_and_internal_are_not_remembered()
    {
        $holiday = Activity::where('is_system', true)->first();

        $this->actingAs($this->member)->post(route('timesheet.store'), $this->payload(['date' => '2026-10-15']));
        $this->actingAs($this->member)->post(route('timesheet.store'), $this->payload(['date' => '2026-12-15']));
        $this->actingAs($this->member)->post(route('timesheet.store'), $this->payload(['date' => '2026-09-15', 'project_id' => Project::internal()->getKey(), 'activity_id' => $holiday->getKey()]));

        $this->assertSame(3, TimeEntry::count());
        $this->assertSame(0, PreviousMonthChange::count());
    }

    public function test_moving_an_entry_out_of_the_previous_month_is_remembered_and_sub_projects_count_for_their_parent()
    {
        $sub = Project::factory()->subProjectOf($this->project)->create();
        $this->actingAs($this->member)->post(route('timesheet.store'), $this->payload(['sub_project_id' => $sub->getKey()]));
        $entry = TimeEntry::firstOrFail();

        $this->actingAs($this->member)->put(route('timesheet.update', $entry), $this->payload(['date' => '2026-10-15', 'sub_project_id' => $sub->getKey()]));

        $this->assertSame(2, PreviousMonthChange::count());
        $this->assertSame([$this->project->getKey()], PreviousMonthChange::pluck('project_id')->unique()->values()->all());
    }

    public function test_each_manager_gets_one_combined_email_per_day_listing_all_changes()
    {
        Notification::fake();
        $second = User::factory()->create();
        $this->project->people()->attach($second->getKey(), ['is_manager' => true]);
        $this->change($this->member);
        $this->change($this->member);
        $this->change($this->member, null, null, '2026-10-27');

        $this->assertSame(4, app(PreviousMonthAlerts::class)->sendPending());

        Notification::assertSentToTimes($this->manager, PreviousMonthEdits::class, 2);
        Notification::assertSentToTimes($second, PreviousMonthEdits::class, 2);
        Notification::assertSentTo($this->manager, PreviousMonthEdits::class, fn (PreviousMonthEdits $mail) => $mail->day->toDateString() === '2026-10-28' && count($mail->sections) === 1 && count($mail->sections[0]['changes']) === 2);
        Notification::assertSentTo($this->manager, PreviousMonthEdits::class, fn (PreviousMonthEdits $mail) => $mail->day->toDateString() === '2026-10-27' && count($mail->sections[0]['changes']) === 1);
        $this->assertSame(0, PreviousMonthChange::whereNull('sent_at')->count());

        Notification::fake();
        $this->assertSame(0, app(PreviousMonthAlerts::class)->sendPending());
        Notification::assertNothingSent();
    }

    public function test_a_recipient_with_several_people_and_projects_gets_one_email_with_a_section_for_each()
    {
        Notification::fake();
        $owner = User::factory()->withRole(UserRole::Owner)->create();
        $people = User::factory()->count(10)->create();
        $solo = Project::factory()->create();
        $other = Project::factory()->create();
        $editor = $this->admin();

        foreach ($people as $person) {
            $this->change($editor, $person, $solo);
        }
        $this->change($editor, $people[0], $other);

        // The Admin is the fallback for the manager-less projects, so the Admin edits are
        // reported to the Owner (the editor is left out of the Admin tier's changes).
        $this->assertSame(1, app(PreviousMonthAlerts::class)->sendPending());

        Notification::assertSentToTimes($owner, PreviousMonthEdits::class, 1);
        Notification::assertSentTo($owner, PreviousMonthEdits::class, fn (PreviousMonthEdits $mail) => count($mail->sections) === 11);
        $this->assertSame(0, PreviousMonthChange::whereNull('sent_at')->count());
    }

    public function test_in_test_mode_no_email_is_sent_but_the_changes_are_marked_sent()
    {
        Notification::fake();
        Setting::put(Setting::TEST_MODE, '1');
        $this->change($this->member);

        $this->assertSame(1, app(PreviousMonthAlerts::class)->sendPending());

        Notification::assertNothingSent();
        $this->assertSame(0, PreviousMonthChange::whereNull('sent_at')->count());
    }

    public function test_different_people_and_projects_share_one_email_as_separate_sections()
    {
        Notification::fake();
        $other = User::factory()->create();
        $globex = Project::factory()->withPeople([$this->member], [$this->manager])->create(['name' => 'Globex']);
        $this->project->people()->attach($other->getKey());
        $this->change($this->member, $this->member);
        $this->change($this->member, $other);
        $this->change($this->member, $this->member, $globex);

        $this->assertSame(1, app(PreviousMonthAlerts::class)->sendPending());

        Notification::assertSentToTimes($this->manager, PreviousMonthEdits::class, 1);
        Notification::assertSentTo($this->manager, PreviousMonthEdits::class, fn (PreviousMonthEdits $mail) => count($mail->sections) === 3);
    }

    public function test_the_person_who_made_the_change_does_not_get_the_email_and_others_still_do()
    {
        Notification::fake();
        $second = User::factory()->create();
        $this->project->people()->attach($second->getKey(), ['is_manager' => true]);
        $this->change($this->manager);
        $this->change($second);

        $this->assertSame(2, app(PreviousMonthAlerts::class)->sendPending());

        Notification::assertSentTo($this->manager, PreviousMonthEdits::class, fn (PreviousMonthEdits $mail) => count($mail->sections[0]['changes']) === 1 && $mail->sections[0]['changes'][0]->editor_id === $second->getKey());
        Notification::assertSentTo($second, PreviousMonthEdits::class, fn (PreviousMonthEdits $mail) => count($mail->sections[0]['changes']) === 1 && $mail->sections[0]['changes'][0]->editor_id === $this->manager->getKey());
    }

    public function test_without_a_manager_left_the_admins_get_it_then_the_owner()
    {
        Notification::fake();
        $admin = $this->admin();
        $secondAdmin = $this->admin('Bob Admin');
        $owner = User::factory()->withRole(UserRole::Owner)->create();

        $this->change($this->manager);
        app(PreviousMonthAlerts::class)->sendPending();

        Notification::assertSentTo($admin, PreviousMonthEdits::class);
        Notification::assertSentTo($secondAdmin, PreviousMonthEdits::class);
        Notification::assertNotSentTo($owner, PreviousMonthEdits::class);
        Notification::assertNotSentTo($this->manager, PreviousMonthEdits::class);

        Notification::fake();
        $this->change($admin);
        $this->change($secondAdmin);
        $lonely = Project::factory()->create();
        $this->change($admin, null, $lonely);
        $this->change($secondAdmin, null, $lonely);
        app(PreviousMonthAlerts::class)->sendPending();

        Notification::assertSentTo($admin, PreviousMonthEdits::class, fn (PreviousMonthEdits $mail) => $mail->sections[0]['changes'][0]->editor_id === $secondAdmin->getKey());
        Notification::assertNotSentTo($owner, PreviousMonthEdits::class);
    }

    public function test_the_owner_is_the_last_resort_and_nobody_left_means_no_email_but_the_change_is_marked_sent()
    {
        Notification::fake();
        $owner = User::factory()->withRole(UserRole::Owner)->create();
        $solo = Project::factory()->create();

        $this->change($owner, null, $solo);
        $this->assertSame(0, app(PreviousMonthAlerts::class)->sendPending());
        Notification::assertNothingSent();
        $this->assertSame(0, PreviousMonthChange::whereNull('sent_at')->count());

        $admin = $this->admin();
        $this->change($admin, null, $solo);
        $this->assertSame(1, app(PreviousMonthAlerts::class)->sendPending());
        Notification::assertSentTo($owner, PreviousMonthEdits::class);
    }

    public function test_a_person_who_is_both_manager_and_admin_gets_each_email_only_once()
    {
        Notification::fake();
        $both = User::factory()->withRole(UserRole::Admin)->manager($this->project)->create();
        $this->change($this->member);

        app(PreviousMonthAlerts::class)->sendPending();

        Notification::assertSentToTimes($both, PreviousMonthEdits::class, 1);
        Notification::assertSentToTimes($this->manager, PreviousMonthEdits::class, 1);
    }

    public function test_the_command_sends_the_pending_emails()
    {
        Notification::fake();
        $this->change($this->member);

        $this->artisan('time:send-previous-month-alerts')->expectsOutputToContain('1 email(s) sent.')->assertSuccessful();

        Notification::assertSentTo($this->manager, PreviousMonthEdits::class);
    }

    public function test_the_email_says_who_changed_what_before_and_after()
    {
        $editor = $this->admin();
        $change = PreviousMonthChange::create([
            'user_id' => $this->member->getKey(), 'project_id' => $this->project->getKey(), 'editor_id' => $editor->getKey(),
            'action' => PreviousMonthChange::UPDATED, 'changed_on' => '2026-10-28',
            'before' => ['date' => '2026-09-15', 'project' => 'Acme', 'activity' => 'Development', 'minutes' => 60, 'billable' => true, 'notes' => null],
            'after' => ['date' => '2026-09-15', 'project' => 'Acme', 'activity' => 'Development', 'minutes' => 150, 'billable' => true, 'notes' => 'Fixes'],
        ]);

        $mail = (new PreviousMonthEdits($change->changed_on, [['person' => $this->member, 'project' => $this->project, 'changes' => [$change->load('editor')]]]))->toMail($this->manager);
        $lines = implode("\n", $mail->introLines);

        $this->assertStringContainsString('John Smith', $mail->subject);
        $this->assertStringContainsString('Ann Admin changed:', $lines);
        $this->assertStringContainsString('15 Sep 2026, Acme, Development, 1h 00m, billable', $lines);
        $this->assertStringContainsString('2h 30m, billable, “Fixes”', $lines);
        $this->assertInstanceOf(AnonymousNotifiable::class, new AnonymousNotifiable);
    }
}
