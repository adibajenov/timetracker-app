<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\OutgoingEmail;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TimeEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OvertimeConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $manager;

    private Project $project;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $this->user = User::factory()->create(['name' => 'John Smith']);
        $this->manager = User::factory()->create(['name' => 'Jane Manager', 'email' => 'jane@example.com']);
        $this->project = Project::factory()->withPeople([$this->user], [$this->manager])->create(['name' => 'Acme']);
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
            'date' => '2026-10-28',
            'project_id' => $this->project->getKey(),
            'activity_id' => $this->activity->getKey(),
            'hours' => 1,
            'minutes' => 0,
            'notes' => 'Extra work',
        ], $overrides);
    }

    private function log(int $minutes, ?User $user = null, string $date = '2026-10-28'): TimeEntry
    {
        return TimeEntry::factory()->create([
            'user_id' => ($user ?? $this->user)->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(),
            'date' => $date, 'duration_minutes' => $minutes,
        ]);
    }

    public function test_up_to_eight_hours_needs_no_confirmation_and_sends_no_email()
    {
        $this->actingAs($this->user)->post(route('timesheet.store'), $this->payload(['hours' => 8]))->assertSessionHasNoErrors();

        $this->assertSame(1, TimeEntry::count());
        $this->assertSame(0, OutgoingEmail::count());
    }

    public function test_an_entry_that_takes_the_day_above_eight_hours_is_not_saved_until_confirmed()
    {
        $this->log(7 * 60);

        $this->actingAs($this->user)->post(route('timesheet.store'), $this->payload(['hours' => 1, 'minutes' => 30]))
            ->assertSessionHasErrors('overtime');

        $this->assertSame(1, TimeEntry::count());
        $this->assertSame(0, OutgoingEmail::count());
    }

    public function test_confirming_saves_the_entry_and_emails_the_project_managers_right_away()
    {
        $this->log(7 * 60);

        $this->actingAs($this->user)->post(route('timesheet.store'), $this->payload(['hours' => 1, 'minutes' => 30, 'overtime_confirmed' => 1]))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, TimeEntry::count());

        $email = OutgoingEmail::sole();

        $this->assertSame([$this->manager->email], $email->to_email);
        $this->assertSame($this->manager->getKey(), $email->user_id);
        $this->assertSame('Overtime: John Smith on 28 Oct 2026', $email->subject);
        $this->assertStringContainsString('8h 30m', $email->html_body);
        $this->assertStringContainsString('1h 30m', $email->html_body);
        $this->assertStringContainsString('Acme', $email->html_body);
        $this->assertFalse($email->sent);
    }

    public function test_every_confirmation_writes_its_own_email_and_sub_projects_use_the_parents_managers()
    {
        $sub = Project::factory()->subProjectOf($this->project)->create(['name' => 'Phase 1']);
        $this->log(8 * 60);

        foreach ([30, 15] as $minutes) {
            $this->actingAs($this->user)->post(route('timesheet.store'), $this->payload(['hours' => 0, 'minutes' => $minutes, 'sub_project_id' => $sub->getKey(), 'overtime_confirmed' => 1]))
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, OutgoingEmail::where('user_id', $this->manager->getKey())->count());
    }

    public function test_the_person_who_is_the_manager_is_not_emailed_and_projects_without_managers_send_nothing()
    {
        $this->project->people()->updateExistingPivot($this->manager->getKey(), ['is_manager' => false]);
        $this->log(8 * 60);

        $this->actingAs($this->user)->post(route('timesheet.store'), $this->payload(['overtime_confirmed' => 1]))->assertSessionHasNoErrors();

        $this->assertSame(0, OutgoingEmail::count());

        $this->project->people()->updateExistingPivot($this->manager->getKey(), ['is_manager' => true]);

        $this->actingAs($this->manager)->post(route('timesheet.store'), $this->payload(['overtime_confirmed' => 1]))->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post(route('timesheet.store'), $this->payload(['hours' => 8, 'minutes' => 30, 'overtime_confirmed' => 1]))->assertSessionHasNoErrors();

        $this->assertSame(0, OutgoingEmail::where('user_id', $this->manager->getKey())->count());
    }

    public function test_editing_asks_only_when_it_raises_the_day_above_the_limit()
    {
        $entry = $this->log(4 * 60);
        $this->log(4 * 60);

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['hours' => 5]))->assertSessionHasErrors('overtime');
        $this->assertSame(240, $entry->fresh()->duration_minutes);

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['hours' => 3]))->assertSessionHasNoErrors();
        $this->assertSame(0, OutgoingEmail::count());

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['hours' => 5, 'overtime_confirmed' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(1, OutgoingEmail::count());
    }

    public function test_an_admin_entering_time_for_someone_else_is_not_asked_and_nobody_is_emailed()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $this->log(8 * 60);

        $this->actingAs($admin)->post(route('timesheet.store'), $this->payload(['user_id' => $this->user->getKey(), 'hours' => 2]))->assertSessionHasNoErrors();

        $this->assertSame(2, TimeEntry::count());
        $this->assertSame(0, OutgoingEmail::count());
    }

    public function test_repeat_asks_once_for_the_whole_copy_and_sends_one_email_when_confirmed()
    {
        $this->log(5 * 60, null, '2026-10-21');
        $this->log(4 * 60, null, '2026-10-21');
        $payload = ['date' => '2026-10-28', 'source' => '2026-10-21'];

        $this->actingAs($this->user)->post(route('timesheet.repeat'), $payload)
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');
        $this->assertSame(0, TimeEntry::whereDate('date', '2026-10-28')->count());
        $this->assertSame(0, OutgoingEmail::count());

        $this->actingAs($this->user)->post(route('timesheet.repeat'), $payload + ['overtime_confirmed' => 1])
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertSame(2, TimeEntry::whereDate('date', '2026-10-28')->count());

        $email = OutgoingEmail::sole();
        $this->assertStringContainsString('9h 00m', $email->html_body);
    }

    public function test_repeat_within_eight_hours_needs_no_confirmation()
    {
        $this->log(4 * 60, null, '2026-10-21');

        $this->actingAs($this->user)->post(route('timesheet.repeat'), ['date' => '2026-10-28', 'source' => '2026-10-21'])
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->assertSame(0, OutgoingEmail::count());
    }

    public function test_the_timesheet_tells_the_form_the_overtime_limit()
    {
        $this->actingAs($this->user)->get(route('timesheet.index'))
            ->assertInertia(fn ($page) => $page->where('overtimeMinutes', TimeEntryService::OVERTIME_MINUTES));
    }
}
