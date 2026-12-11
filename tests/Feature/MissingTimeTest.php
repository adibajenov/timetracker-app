<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\MissingTimeController;
use App\Models\Activity;
use App\Models\MonthApproval;
use App\Models\OutgoingEmail;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MissingTimeTest extends TestCase
{
    use RefreshDatabase;

    /** The ten weekdays (Monday to Friday) from 14 to 27 October 2026, the two weeks before the 28th. */
    private const WEEKDAYS = ['14', '15', '16', '19', '20', '21', '22', '23', '26', '27'];

    private User $admin;

    private User $manager;

    private User $ann;

    private User $bob;

    private User $cara;

    private Project $mine;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-28 10:00:00');

        $joined = ['created_at' => '2026-01-01 09:00:00'];

        $this->admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Alice Admin'] + $joined);
        $this->manager = User::factory()->create(['name' => 'Jane Manager'] + $joined);
        $this->ann = User::factory()->create(['name' => 'Ann Active'] + $joined);
        $this->bob = User::factory()->create(['name' => 'Bob Busy'] + $joined);
        $this->cara = User::factory()->create(['name' => 'Cara Elsewhere'] + $joined);

        $this->mine = Project::factory()->withPeople([$this->ann, $this->bob], [$this->manager])->create(['name' => 'Mine']);
        Project::factory()->withPeople([$this->cara])->create(['name' => 'Other']);
        $this->activity = Activity::factory()->create();

        foreach (self::WEEKDAYS as $day) {
            $this->log($this->manager, "2026-10-$day");
            $this->log($this->bob, "2026-10-$day");
        }
    }

    private function log(User $user, string $date): void
    {
        TimeEntry::factory()->create([
            'user_id' => $user->getKey(), 'project_id' => $this->mine->getKey(), 'activity_id' => $this->activity->getKey(),
            'date' => $date, 'duration_minutes' => 480,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function people(User $actor): array
    {
        return $this->actingAs($actor)->get(route('missing-time.index'))->viewData('page')['props']['people'];
    }

    public function test_the_page_lists_people_with_three_or_more_missing_weekdays_and_their_dates()
    {
        $this->log($this->ann, '2026-10-10');
        $dina = User::factory()->create(['name' => 'Dina Mostly', 'created_at' => '2026-01-01']);
        $this->mine->people()->attach($dina->getKey());

        foreach (array_slice(self::WEEKDAYS, 2) as $day) {
            $this->log($dina, "2026-10-$day");
        }

        $people = collect($this->people($this->admin))->keyBy('name');

        $this->assertSame(['Ann Active', 'Cara Elsewhere'], $people->keys()->all());
        $this->assertCount(10, $people['Ann Active']['dates']);
        $this->assertSame('2026-10-14', $people['Ann Active']['dates'][0]);
        $this->assertSame('2026-10-10', $people['Ann Active']['lastLogged']);
        $this->assertNull($people['Cara Elsewhere']['lastLogged']);
        $this->assertFalse($people['Ann Active']['remindedToday']);
    }

    public function test_approved_months_admins_and_the_owner_are_left_out()
    {
        User::factory()->withRole(UserRole::Owner)->create(['created_at' => '2026-01-01']);
        $eve = User::factory()->create(['name' => 'Eve Approved', 'created_at' => '2026-01-01']);
        MonthApproval::create(['user_id' => $eve->getKey(), 'month' => '2026-10-01', 'approved' => true, 'approved_by' => $this->admin->getKey(), 'approved_at' => now()]);

        $names = collect($this->people($this->admin))->pluck('name')->all();

        $this->assertSame(['Ann Active', 'Cara Elsewhere'], $names);
    }

    public function test_a_manager_only_sees_the_people_on_their_projects_and_users_and_guests_are_kept_out()
    {
        $this->assertSame(['Ann Active'], collect($this->people($this->manager))->pluck('name')->all());

        $this->actingAs($this->ann)->get(route('missing-time.index'))->assertForbidden();

        auth()->logout();
        $this->get(route('missing-time.index'))->assertRedirect(route('login'));
    }

    public function test_the_page_tells_the_form_who_can_open_timesheets()
    {
        $this->actingAs($this->admin)->get(route('missing-time.index'))->assertInertia(fn (Assert $page) => $page->where('canOpenTimesheet', true));
        $this->actingAs($this->manager)->get(route('missing-time.index'))->assertInertia(fn (Assert $page) => $page->where('canOpenTimesheet', false));
    }

    public function test_a_reminder_writes_one_email_for_the_person_with_the_missing_days()
    {
        $this->actingAs($this->admin)->post(route('missing-time.reminder', $this->ann))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $email = OutgoingEmail::sole();

        $this->assertSame(MissingTimeController::REMINDER_SUBJECT, $email->subject);
        $this->assertSame($this->ann->getKey(), $email->user_id);
        $this->assertSame([$this->ann->email], $email->to_email);
        $this->assertFalse($email->sent);
        $this->assertStringContainsString('Wed 14 Oct', $email->html_body);
        $this->assertStringContainsString('Tue 27 Oct', $email->html_body);
        $this->assertStringContainsString('date=2026-10-14', $email->html_body);
        $this->assertStringContainsString('Alice Admin', $email->html_body);

        $this->assertTrue(collect($this->people($this->admin))->firstWhere('name', 'Ann Active')['remindedToday']);
    }

    public function test_only_one_reminder_is_written_per_person_per_day()
    {
        $this->actingAs($this->admin)->post(route('missing-time.reminder', $this->ann));
        $this->actingAs($this->manager)->post(route('missing-time.reminder', $this->ann))
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

        $this->assertSame(1, OutgoingEmail::count());

        $this->travelTo('2026-10-29 10:00:00');
        $this->actingAs($this->admin)->post(route('missing-time.reminder', $this->ann))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->assertSame(2, OutgoingEmail::count());
    }

    public function test_nothing_is_written_for_a_person_with_no_missing_time()
    {
        $this->actingAs($this->admin)->post(route('missing-time.reminder', $this->bob))
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

        $this->assertSame(0, OutgoingEmail::count());
    }

    public function test_managers_can_only_remind_their_own_people_and_nobody_can_remind_admins_or_themselves()
    {
        $this->actingAs($this->manager)->post(route('missing-time.reminder', $this->cara))->assertForbidden();
        $this->actingAs($this->manager)->post(route('missing-time.reminder', $this->admin))->assertForbidden();
        $this->actingAs($this->manager)->post(route('missing-time.reminder', $this->manager))->assertForbidden();
        $this->actingAs($this->ann)->post(route('missing-time.reminder', $this->cara))->assertForbidden();
        $this->actingAs($this->admin)->post(route('missing-time.reminder', $this->admin))->assertForbidden();

        $this->assertSame(0, OutgoingEmail::count());

        $this->actingAs($this->manager)->post(route('missing-time.reminder', $this->ann))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->assertSame(1, OutgoingEmail::count());
    }
}
