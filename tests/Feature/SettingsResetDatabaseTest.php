<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\MonthApproval;
use App\Models\PreviousMonthChange;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SettingsResetDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $internal;

    private Project $internalSub;

    private Activity $internalActivity;

    private Activity $otherActivity;

    private Project $client;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->withRole(UserRole::Owner)->create();
        $this->internal = Project::internal();
        $this->internalSub = Project::factory()->subProjectOf($this->internal)->create(['name' => 'Training']);
        $this->internalActivity = Activity::factory()->create(['name' => 'Onboarding']);
        $this->internal->activities()->attach($this->internalActivity->getKey());
        $this->otherActivity = Activity::factory()->create(['name' => 'Development']);

        $this->person = User::factory()->create();
        $this->client = Project::factory()->withPeople([$this->person])->create(['name' => 'Acme']);
        $this->client->activities()->attach($this->otherActivity->getKey());
        $subClient = Project::factory()->subProjectOf($this->client)->create();
        Project::factory()->create()->delete();
        User::factory()->create()->delete();

        TimeEntry::factory()->create(['user_id' => $this->person->getKey(), 'project_id' => $subClient->getKey(), 'activity_id' => $this->otherActivity->getKey()]);
        MonthApproval::create(['user_id' => $this->person->getKey(), 'month' => '2026-09-01', 'approved' => true, 'approved_by' => $this->owner->getKey(), 'approved_at' => now()]);
        PreviousMonthChange::create(['user_id' => $this->person->getKey(), 'project_id' => $this->client->getKey(), 'editor_id' => $this->owner->getKey(), 'action' => 'created', 'before' => null, 'after' => ['x' => 1], 'changed_on' => now()->toDateString()]);
        AuditLog::create(['actor_id' => $this->person->getKey(), 'action' => AuditAction::SettingsChanged->value, 'subject_summary' => 'old']);
        Setting::put(Setting::TEST_MODE, '0');
    }

    public function test_the_owner_resets_the_database_and_keeps_internal_and_their_account()
    {
        $this->actingAs($this->owner)->from(route('settings.edit'))
            ->delete(route('settings.reset-database'))
            ->assertRedirect(route('settings.edit'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->assertSame([$this->owner->getKey()], User::withTrashed()->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$this->internal->getKey(), $this->internalSub->getKey()],
            Project::withTrashed()->pluck('id')->all(),
        );
        $this->assertTrue(Activity::where('is_system', true)->exists());
        $this->assertDatabaseHas('activities', ['id' => $this->internalActivity->getKey()]);
        $this->assertDatabaseMissing('activities', ['id' => $this->otherActivity->getKey()]);
        $this->assertSame(0, TimeEntry::count());
        $this->assertSame(0, MonthApproval::count());
        $this->assertSame(0, PreviousMonthChange::count());
        $this->assertDatabaseCount('activity_project', $this->internal->activities()->count());
        $this->assertTrue($this->owner->projects()->whereKey($this->internal->getKey())->exists());
        $this->assertDatabaseCount('project_user', \DB::table('project_user')->where('project_id', $this->internal->getKey())->count());
    }

    public function test_the_history_is_wiped_but_the_reset_is_recorded_and_settings_stay()
    {
        $this->actingAs($this->owner)->delete(route('settings.reset-database'));

        $logs = AuditLog::all();

        $this->assertCount(1, $logs);
        $this->assertSame(AuditAction::DatabaseReset->value, $logs[0]->action->value ?? $logs[0]->action);
        $this->assertSame($this->owner->getKey(), $logs[0]->actor_id);
        $this->assertFalse(Setting::testMode());
    }

    public function test_only_the_owner_can_reset_and_nothing_is_deleted_otherwise()
    {
        foreach ([User::factory()->withRole(UserRole::Admin)->create(), User::factory()->manager()->create(), $this->person] as $actor) {
            $this->actingAs($actor)->delete(route('settings.reset-database'))->assertForbidden();
        }

        auth()->logout();
        $this->delete(route('settings.reset-database'))->assertRedirect(route('login'));

        $this->assertSame(1, TimeEntry::count());
        $this->assertTrue(User::whereKey($this->person->getKey())->exists());
    }

    public function test_only_the_owner_is_offered_the_reset_on_the_settings_page()
    {
        $this->actingAs($this->owner)->get(route('settings.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('canResetDatabase', true));

        $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())->get(route('settings.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('canResetDatabase', false));
    }
}
