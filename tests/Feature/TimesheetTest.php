<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\Billability;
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

class TimesheetTest extends TestCase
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
            'minutes' => 30,
            'notes' => 'Sprint work',
        ], $overrides);
    }

    private function save(array $overrides = [], ?User $actor = null)
    {
        return $this->actingAs($actor ?? $this->user)->post(route('timesheet.store'), $this->payload($overrides));
    }

    private function admin(): User
    {
        return User::factory()->withRole(UserRole::Admin)->create();
    }

    public function test_the_owner_has_no_timesheet_and_nobody_can_enter_time_for_the_owner()
    {
        $owner = User::factory()->withRole(UserRole::Owner)->create();
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $payload = ['date' => '2026-10-27', 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(), 'hours' => 1, 'minutes' => 0];

        $this->actingAs($owner)->get(route('timesheet.index'))->assertForbidden();
        $this->actingAs($owner)->post(route('timesheet.store'), $payload)->assertForbidden();
        $this->actingAs($admin)->get(route('timesheet.index', ['user' => $owner->getKey()]))->assertForbidden();
        $this->actingAs($admin)->post(route('timesheet.store'), ['user_id' => $owner->getKey()] + $payload)->assertForbidden();

        $this->actingAs($admin)->get(route('timesheet.index'))
            ->assertInertia(fn (Assert $page) => $page->where('people', fn ($people) => collect($people)->pluck('id')->doesntContain($owner->getKey())));

        $this->assertDatabaseCount('time_entries', 0);
    }

    public function test_the_timesheet_needs_a_login()
    {
        $this->get(route('timesheet.index'))->assertRedirect(route('login'));
    }

    public function test_the_page_opens_on_today_with_the_allowed_date_range_and_form_options()
    {
        $this->actingAs($this->user)->get(route('timesheet.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('timesheet/index')
                ->where('date', '2026-10-28')
                ->where('today', '2026-10-28')
                ->where('dateRange.min', '2026-09-01')
                ->where('dateRange.max', '2026-12-31')
                ->where('month.status', 'open')
                ->where('month.isPreviousMonth', false)
                ->where('person.isSelf', true)
                ->where('people', [])
                ->has('projects', 2)
                ->where('projects.0.name', 'Internal')
                ->where('projects.1.name', 'Acme')
                ->where('projects.1.activities.1.name', 'Development')
                ->where('projects.1.activities.0.name', 'Legal Holiday')
                ->where('projects.1.activities.0.billable', false)
                ->where('projects.1.activities.1.billable', true));
    }

    public function test_only_admins_can_open_or_enter_time_for_someone_else()
    {
        $manager = User::factory()->manager()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('timesheet.index', ['user' => $this->user->getKey()]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('person.name', 'John Smith')
                ->where('person.isSelf', false)
                ->has('people', 3));

        $this->actingAs($manager)->get(route('timesheet.index', ['user' => $this->user->getKey()]))->assertForbidden();
        $this->actingAs($manager)->post(route('timesheet.store'), $this->payload(['user_id' => $this->user->getKey()]))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('timesheet.index', ['user' => $this->user->getKey()]))->assertForbidden();

        $this->assertSame(0, TimeEntry::count());
    }

    public function test_an_entry_is_added_on_the_lowest_project_level_and_audited()
    {
        $sub = Project::factory()->subProjectOf($this->project)->create(['name' => 'Phase 1']);

        $response = $this->save(['sub_project_id' => $sub->getKey()]);

        $response->assertRedirect(route('timesheet.index', ['date' => '2026-10-28']));
        $response->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $entry = TimeEntry::firstOrFail();
        $this->assertSame($sub->getKey(), $entry->project_id);
        $this->assertSame(90, $entry->duration_minutes);
        $this->assertSame('Sprint work', $entry->notes);
        $this->assertTrue($entry->billable);
        $this->assertSame($this->user->getKey(), $entry->created_by);
        $this->assertSame('Acme › Phase 1', $entry->projectLabel());

        $log = AuditLog::firstWhere('action', AuditAction::TimeEntryCreated->value);
        $this->assertSame($this->user->getKey(), $log->person_id);
        $this->assertNull($log->before);
        $this->assertSame(90, $log->after['minutes']);
        $this->assertSame('Acme › Phase 1', $log->after['project']);
        $this->assertSame('John Smith · 28 Oct 2026 · Acme › Phase 1 · Development', $log->subject_summary);
    }

    public function test_the_time_must_be_greater_than_zero_and_in_range()
    {
        $this->save(['hours' => 0, 'minutes' => 0])->assertSessionHasErrors(['hours' => 'Enter a time greater than zero.']);
        $this->save(['minutes' => 60])->assertSessionHasErrors('minutes');
        $this->save(['minutes' => -1])->assertSessionHasErrors('minutes');
        $this->save(['hours' => 25])->assertSessionHasErrors('hours');
        $this->save(['hours' => '1.5'])->assertSessionHasErrors('hours');
        $this->save(['hours' => 0, 'minutes' => 15])->assertSessionHasNoErrors();
        $this->save(['hours' => '', 'minutes' => 20])->assertSessionHasNoErrors();
        $this->save(['hours' => 2, 'minutes' => ''])->assertSessionHasNoErrors();
        $this->save(['hours' => '', 'minutes' => ''])->assertSessionHasErrors('hours');

        $this->assertSame([15, 20, 120], TimeEntry::orderBy('id')->pluck('duration_minutes')->all());
    }

    public function test_a_day_cannot_add_up_to_more_than_24_hours_but_exactly_24_is_fine()
    {
        TimeEntry::factory()->create(['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(), 'duration_minutes' => 23 * 60]);

        $this->save(['hours' => 1, 'minutes' => 1])
            ->assertSessionHasErrors(['hours' => 'A day cannot add up to more than 24 hours (23h 00m already logged on this day).']);
        $this->save(['hours' => 1, 'minutes' => 0, 'overtime_confirmed' => 1])->assertSessionHasNoErrors();

        $this->assertSame(24 * 60, TimeEntry::sum('duration_minutes'));
    }

    public function test_editing_does_not_count_the_entry_itself_towards_the_day_total()
    {
        $entry = TimeEntry::factory()->create(['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(), 'duration_minutes' => 23 * 60]);

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['hours' => 24, 'minutes' => 0, 'overtime_confirmed' => 1]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1440, $entry->fresh()->duration_minutes);
    }

    public function test_going_above_the_high_daily_hours_limit_warns_but_still_saves()
    {
        $this->save(['hours' => 9, 'minutes' => 0, 'overtime_confirmed' => 1])->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $response = $this->save(['hours' => 0, 'minutes' => 30, 'overtime_confirmed' => 1]);

        $response->assertSessionHas('inertia.flash_data.toast.type', 'warning');
        $this->assertSame(9 * 60 + 30, TimeEntry::sum('duration_minutes'));

        Setting::put(Setting::HIGH_DAILY_HOURS_THRESHOLD, '12');
        $this->save(['hours' => 1, 'overtime_confirmed' => 1])->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->actingAs($this->user)->get(route('timesheet.index'))->assertInertia(fn (Assert $page) => $page
            ->where('highDailyHours', 12)
            ->where('dayTotal', 11 * 60)
            ->where('aboveLimit', false));
    }

    public function test_time_can_be_added_in_the_current_and_previous_month_and_up_to_two_months_ahead()
    {
        foreach (['2026-09-01', '2026-09-30', '2026-10-01', '2026-12-31'] as $date) {
            $this->save(['date' => $date, 'hours' => 1, 'minutes' => 0])->assertSessionHasNoErrors();
        }

        $this->assertSame(4, TimeEntry::count());
    }

    public function test_dates_further_ahead_are_refused_with_the_latest_allowed_date()
    {
        $this->save(['date' => '2027-01-01'])
            ->assertSessionHasErrors(['date' => 'The latest date you can use is 31 Dec 2026.']);

        $this->assertSame(0, TimeEntry::count());
    }

    public function test_months_older_than_the_previous_month_are_locked_for_everyone_admins_included()
    {
        $this->save(['date' => '2026-08-31'])->assertSessionHasErrors('date');

        $this->actingAs($this->admin())->post(route('timesheet.store'), $this->payload(['date' => '2026-08-31', 'user_id' => $this->user->getKey()]))
            ->assertSessionHasErrors('date');

        $this->assertSame(0, TimeEntry::count());

        $this->actingAs($this->user)->get(route('timesheet.index', ['date' => '2026-08-15']))
            ->assertInertia(fn (Assert $page) => $page->where('month.status', 'locked')->has('month.problem'));
    }

    public function test_the_window_moves_with_the_current_date()
    {
        $this->travelTo('2026-11-02 09:00:00');

        $this->save(['date' => '2026-09-30'])->assertSessionHasErrors('date');
        $this->save(['date' => '2026-10-01'])->assertSessionHasNoErrors();
        $this->save(['date' => '2027-01-31'])->assertSessionHasNoErrors();
        $this->save(['date' => '2027-02-01'])->assertSessionHasErrors('date');
    }

    public function test_an_approved_month_blocks_adding_editing_and_deleting_even_for_admins()
    {
        $entry = TimeEntry::factory()->create(['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(), 'date' => '2026-09-10']);
        MonthApproval::create(['user_id' => $this->user->getKey(), 'month' => '2026-09-01', 'approved' => true]);
        $admin = $this->admin();

        $this->save(['date' => '2026-09-12'])->assertSessionHasErrors('date');
        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['date' => '2026-09-10', 'hours' => 5]))->assertSessionHasErrors('date');
        $this->actingAs($this->user)->delete(route('timesheet.destroy', $entry))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->actingAs($admin)->post(route('timesheet.store'), $this->payload(['date' => '2026-09-12', 'user_id' => $this->user->getKey()]))->assertSessionHasErrors('date');
        $this->actingAs($admin)->delete(route('timesheet.destroy', $entry))->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertModelExists($entry);
        $this->assertSame(60, $entry->fresh()->duration_minutes);

        $this->actingAs($this->user)->get(route('timesheet.index', ['date' => '2026-09-10']))
            ->assertInertia(fn (Assert $page) => $page->where('month.status', 'approved')->where('month.isPreviousMonth', true));

        MonthApproval::query()->update(['approved' => false]);
        $this->save(['date' => '2026-09-12'])->assertSessionHasNoErrors();
    }

    public function test_the_project_must_be_one_of_the_persons_active_projects()
    {
        $other = Project::factory()->create();
        $inactive = Project::factory()->inactive()->withPeople([$this->user])->create();
        $deleted = Project::factory()->withPeople([$this->user])->create();
        $deleted->delete();

        $this->save(['project_id' => $other->getKey()])->assertSessionHasErrors(['project_id' => 'Choose one of your projects.']);
        $this->save(['project_id' => $inactive->getKey()])->assertSessionHasErrors(['project_id' => 'This project is inactive and accepts no new time.']);
        $this->save(['project_id' => $deleted->getKey()])->assertSessionHasErrors('project_id');
        $this->save(['project_id' => 9999])->assertSessionHasErrors('project_id');

        $this->save(['project_id' => Project::internal()->getKey(), 'activity_id' => Activity::where('is_system', true)->value('id')])
            ->assertSessionHasNoErrors();
    }

    public function test_the_sub_project_must_belong_to_the_project_and_be_active()
    {
        $mine = Project::factory()->subProjectOf($this->project)->inactive()->create();
        $foreign = Project::factory()->subProjectOf(Project::factory()->create())->create();

        $this->save(['sub_project_id' => $foreign->getKey()])->assertSessionHasErrors('sub_project_id');
        $this->save(['sub_project_id' => $mine->getKey()])->assertSessionHasErrors('sub_project_id');
        $this->save(['sub_project_id' => ''])->assertSessionHasNoErrors();
    }

    public function test_the_activity_must_be_enabled_on_the_project_and_legal_holiday_always_is()
    {
        $notEnabled = Activity::factory()->create();
        $inactive = Activity::factory()->inactive()->create();
        $this->project->activities()->attach($inactive->getKey());
        $holiday = Activity::where('is_system', true)->first();

        $this->save(['activity_id' => $notEnabled->getKey()])->assertSessionHasErrors(['activity_id' => 'Choose an activity that is enabled on this project.']);
        $this->save(['activity_id' => $inactive->getKey()])->assertSessionHasErrors('activity_id');
        $this->save(['activity_id' => $holiday->getKey()])->assertSessionHasNoErrors();

        $this->assertTrue(TimeEntry::firstOrFail()->activity->is_system);
    }

    public function test_the_billable_value_is_saved_with_the_entry()
    {
        $nonBillable = Activity::factory()->withBillability(Billability::NonBillable)->create();
        $overridden = Activity::factory()->create();
        $this->project->activities()->attach([$nonBillable->getKey() => ['is_billable' => null], $overridden->getKey() => ['is_billable' => false]]);
        $holiday = Activity::where('is_system', true)->first();

        $billable = fn (Activity $activity) => TimeEntry::where('activity_id', $activity->getKey())->value('billable');

        foreach ([$this->activity, $nonBillable, $overridden, $holiday] as $activity) {
            $this->save(['activity_id' => $activity->getKey(), 'hours' => 1, 'minutes' => 0]);
        }

        $this->assertTrue((bool) $billable($this->activity));
        $this->assertFalse((bool) $billable($nonBillable));
        $this->assertFalse((bool) $billable($overridden));
        $this->assertFalse((bool) $billable($holiday));
    }

    public function test_an_entry_can_be_edited_and_the_change_is_audited()
    {
        $entry = TimeEntry::factory()->create([
            'user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(),
            'activity_id' => $this->activity->getKey(), 'duration_minutes' => 60, 'notes' => 'Old',
        ]);

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['hours' => 2, 'minutes' => 15, 'notes' => 'New', 'date' => '2026-10-27']))
            ->assertRedirect(route('timesheet.index', ['date' => '2026-10-27']));

        $entry->refresh();
        $this->assertSame(135, $entry->duration_minutes);
        $this->assertSame('New', $entry->notes);
        $this->assertSame('2026-10-27', $entry->date->toDateString());
        $this->assertSame($this->user->getKey(), $entry->updated_by);

        $log = AuditLog::firstWhere('action', AuditAction::TimeEntryUpdated->value);
        $this->assertSame(60, $log->before['minutes']);
        $this->assertSame(135, $log->after['minutes']);
        $this->assertSame('2026-10-28', $log->before['date']);
    }

    public function test_an_unchanged_save_writes_no_audit_entry()
    {
        $entry = TimeEntry::factory()->create([
            'user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(),
            'activity_id' => $this->activity->getKey(), 'duration_minutes' => 90, 'notes' => 'Sprint work',
        ]);

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(0, AuditLog::count());
    }

    public function test_an_entry_cannot_be_moved_into_a_locked_month_and_old_entries_stay_locked()
    {
        $entry = TimeEntry::factory()->create(['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey()]);
        $old = TimeEntry::factory()->create(['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey(), 'date' => '2026-07-10']);

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['date' => '2026-07-10']))->assertSessionHasErrors('date');
        $this->actingAs($this->user)->put(route('timesheet.update', $old), $this->payload())->assertSessionHasErrors('date');
        $this->actingAs($this->user)->delete(route('timesheet.destroy', $old))->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertSame('2026-10-28', $entry->fresh()->date->toDateString());
        $this->assertModelExists($old);
    }

    public function test_an_old_entry_can_still_be_edited_after_its_project_became_inactive_unless_the_project_changes()
    {
        $entry = TimeEntry::factory()->create(['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey()]);
        $this->project->update(['is_active' => false]);

        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['hours' => 3, 'minutes' => 0]))->assertSessionHasNoErrors();
        $this->assertSame(180, $entry->fresh()->duration_minutes);

        $second = Project::factory()->inactive()->withPeople([$this->user])->create();
        $this->actingAs($this->user)->put(route('timesheet.update', $entry), $this->payload(['project_id' => $second->getKey()]))->assertSessionHasErrors('project_id');
    }

    public function test_people_edit_and_delete_only_their_own_entries_and_admins_anyones()
    {
        $entry = TimeEntry::factory()->create(['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey()]);
        $manager = User::factory()->manager()->create();
        $stranger = User::factory()->create();

        foreach ([$manager, $stranger] as $actor) {
            $this->actingAs($actor)->put(route('timesheet.update', $entry), $this->payload(['user_id' => $actor->getKey()]))->assertForbidden();
            $this->actingAs($actor)->delete(route('timesheet.destroy', $entry))->assertForbidden();
        }

        $this->assertModelExists($entry);

        $admin = $this->admin();
        $this->actingAs($admin)->put(route('timesheet.update', $entry), $this->payload(['hours' => 4, 'minutes' => 0]))
            ->assertRedirect(route('timesheet.index', ['date' => '2026-10-28', 'user' => $this->user->getKey()]));
        $this->assertSame(240, $entry->fresh()->duration_minutes);
        $this->assertSame($admin->getKey(), $entry->fresh()->updated_by);

        $this->actingAs($admin)->delete(route('timesheet.destroy', $entry))->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertModelMissing($entry);

        $log = AuditLog::firstWhere('action', AuditAction::TimeEntryDeleted->value);
        $this->assertSame($admin->getKey(), $log->actor_id);
        $this->assertSame($this->user->getKey(), $log->person_id);
        $this->assertSame(240, $log->before['minutes']);
        $this->assertNull($log->after);
    }

    public function test_an_admin_enters_time_for_someone_else_with_the_persons_projects()
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('timesheet.store'), $this->payload(['user_id' => $this->user->getKey()]))
            ->assertRedirect(route('timesheet.index', ['date' => '2026-10-28', 'user' => $this->user->getKey()]));

        $entry = TimeEntry::firstOrFail();
        $this->assertSame($this->user->getKey(), $entry->user_id);
        $this->assertSame($admin->getKey(), $entry->created_by);

        $this->actingAs($admin)->post(route('timesheet.store'), $this->payload(['user_id' => $admin->getKey()]))
            ->assertSessionHasErrors(['project_id' => 'Choose one of your projects.']);
    }

    public function test_the_page_shows_the_days_entries_and_the_month_calendar()
    {
        $row = ['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey()];
        TimeEntry::factory()->create($row + ['date' => '2026-10-28', 'duration_minutes' => 450]);
        TimeEntry::factory()->create($row + ['date' => '2026-10-28', 'duration_minutes' => 60]);
        TimeEntry::factory()->create($row + ['date' => '2026-10-27', 'duration_minutes' => 120]);
        TimeEntry::factory()->create(['activity_id' => $this->activity->getKey(), 'project_id' => $this->project->getKey(), 'date' => '2026-10-28']);

        $this->actingAs($this->user)->get(route('timesheet.index'))->assertInertia(fn (Assert $page) => $page
            ->has('entries', 2)
            ->where('entries.0.projectLabel', 'Acme')
            ->where('entries.0.minutes', 450)
            ->where('dayTotal', 510)
            ->where('aboveLimit', false)
            ->where('calendar.label', 'October 2026')
            ->where('calendar.monthTotal', 630)
            ->where('calendar.previous', '2026-09-01')
            ->where('calendar.next', '2026-11-01')
            ->has('calendar.weeks', 5)
            ->where('calendar.weeks.0.0.date', '2026-09-28')
            ->where('calendar.weeks.0.0.inMonth', false)
            ->where('calendar.weeks.4.2.date', '2026-10-28')
            ->where('calendar.weeks.4.2.total', 510)
            ->where('calendar.weeks.4.2.isToday', true)
            ->where('calendar.weeks.4.1.total', 120)
            ->where('calendar.weeks.4.1.isGap', false)
            ->where('calendar.weeks.3.0.isGap', true)
            ->where('calendar.weeks.3.5.isGap', false)
            ->where('calendar.weeks.4.3.isGap', false));
    }

    public function test_moving_to_the_current_month_selects_today_and_other_months_their_first_day()
    {
        $this->actingAs($this->user)->get(route('timesheet.index', ['date' => '2026-11-15']))
            ->assertInertia(fn (Assert $page) => $page->where('calendar.previous', '2026-10-28')->where('calendar.next', '2026-12-01'));
    }

    public function test_deleted_projects_keep_their_time_visible()
    {
        $entry = TimeEntry::factory()->create(['user_id' => $this->user->getKey(), 'project_id' => $this->project->getKey(), 'activity_id' => $this->activity->getKey()]);
        $this->project->delete();

        $this->actingAs($this->user)->get(route('timesheet.index'))
            ->assertInertia(fn (Assert $page) => $page->where('entries.0.projectLabel', 'Acme')->has('projects', 1));
        $this->assertModelExists($entry);
    }
}
