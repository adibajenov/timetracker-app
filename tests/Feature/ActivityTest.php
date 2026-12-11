<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\Billability;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Database\Seeders\ActivitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->withRole(UserRole::Admin)->create();
    }

    private function legalHoliday(): Activity
    {
        return Activity::where('is_system', true)->firstOrFail();
    }

    public function test_legal_holiday_exists_and_is_a_locked_non_billable_system_activity()
    {
        $holiday = $this->legalHoliday();

        $this->assertSame('Legal Holiday', $holiday->name);
        $this->assertSame(Billability::NonBillable, $holiday->default_billability);
        $this->assertTrue($holiday->is_active);
    }

    public function test_the_seeder_adds_the_starting_activities_once()
    {
        $this->seed(ActivitySeeder::class);
        $this->seed(ActivitySeeder::class);

        $this->assertSame(16, Activity::count());
        $this->assertSame(Billability::NonBillable, Activity::where('name', 'Vacation')->first()->default_billability);
        $this->assertSame(Billability::Configurable, Activity::where('name', 'Development')->first()->default_billability);
    }

    public function test_guests_are_sent_to_login()
    {
        $this->get(route('activities.index'))->assertRedirect(route('login'));
        $this->post(route('activities.store'), [])->assertRedirect(route('login'));
    }

    public function test_everyone_can_open_the_list_but_only_admins_see_the_whole_catalogue()
    {
        Activity::factory()->create(['name' => 'Development']);
        Activity::factory()->inactive()->create(['name' => 'Old work']);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('activities.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('activities/index')
                ->has('activities', 3)
                ->where('canManage', true));

        foreach ([User::factory()->manager()->create(), User::factory()->create()] as $person) {
            $this->actingAs($person)
                ->get(route('activities.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('activities', 1)
                    ->where('activities.0.name', 'Legal Holiday')
                    ->where('canManage', false));
        }
    }

    public function test_the_list_can_be_searched_and_filtered()
    {
        Activity::factory()->create(['name' => 'Development']);
        Activity::factory()->withBillability(Billability::Billable)->create(['name' => 'Design']);
        Activity::factory()->inactive()->create(['name' => 'Old work']);

        $names = fn (array $query) => collect(
            $this->actingAs($this->admin())->get(route('activities.index', $query))
                ->viewData('page')['props']['activities'],
        )->pluck('name')->all();

        $this->assertSame(['Design'], $names(['q' => 'des']));
        $this->assertSame(['Design'], $names(['billability' => 'billable']));
        $this->assertSame(['Old work'], $names(['status' => 'inactive']));
        $this->assertSame(['Design', 'Development', 'Legal Holiday'], $names(['status' => 'active']));
        $this->assertSame([], $names(['q' => '%']));
    }

    public function test_only_admins_can_open_the_add_and_detail_pages()
    {
        $activity = Activity::factory()->create();

        foreach ([UserRole::Owner, UserRole::Admin] as $role) {
            $actor = User::factory()->withRole($role)->create();

            $this->actingAs($actor)->get(route('activities.create'))->assertOk();
            $this->actingAs($actor)->get(route('activities.show', $activity))->assertOk();
        }

        foreach ([User::factory()->manager()->create(), User::factory()->create()] as $actor) {
            $this->actingAs($actor)->get(route('activities.create'))->assertForbidden();
            $this->actingAs($actor)->get(route('activities.show', $activity))->assertForbidden();
            $this->actingAs($actor)->post(route('activities.store'), [
                'name' => 'Sneaky', 'default_billability' => 'billable', 'is_active' => true,
            ])->assertForbidden();
            $this->actingAs($actor)->put(route('activities.update', $activity), [
                'name' => 'Sneaky', 'default_billability' => 'billable', 'is_active' => true,
            ])->assertForbidden();
            $this->actingAs($actor)->delete(route('activities.destroy', $activity))->assertForbidden();
        }

        $this->assertSame(0, Activity::where('name', 'Sneaky')->count());
        $this->assertTrue($activity->fresh()->exists());
    }

    public function test_an_admin_can_add_an_activity_and_it_is_audited()
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('activities.store'), [
            'name' => 'Workshops',
            'default_billability' => 'billable',
            'is_active' => true,
        ]);

        $activity = Activity::where('name', 'Workshops')->firstOrFail();

        $response->assertRedirect(route('activities.show', $activity));
        $response->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertSame(Billability::Billable, $activity->default_billability);
        $this->assertFalse($activity->is_system);

        $log = AuditLog::firstWhere('action', AuditAction::ActivityAdded->value);
        $this->assertSame($admin->getKey(), $log->actor_id);
        $this->assertNull($log->before);
        $this->assertSame('billable', $log->after['default_billability']);
    }

    public function test_adding_validates_the_fields()
    {
        Activity::factory()->create(['name' => 'Development']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('activities.store'), [
            'name' => 'Development', 'default_billability' => 'billable', 'is_active' => true,
        ])->assertSessionHasErrors(['name' => 'An activity with this name already exists.']);

        $this->actingAs($admin)->post(route('activities.store'), [
            'name' => '', 'default_billability' => 'nonsense', 'is_active' => true,
        ])->assertSessionHasErrors(['name', 'default_billability']);
    }

    public function test_an_admin_can_change_an_activity_and_the_change_is_audited()
    {
        $activity = Activity::factory()->create(['name' => 'Design']);
        $admin = $this->admin();

        $response = $this->actingAs($admin)->put(route('activities.update', $activity), [
            'name' => 'UX Design',
            'default_billability' => 'non_billable',
            'is_active' => false,
        ]);

        $response->assertRedirect(route('activities.show', $activity));
        $activity->refresh();
        $this->assertSame('UX Design', $activity->name);
        $this->assertSame(Billability::NonBillable, $activity->default_billability);
        $this->assertFalse($activity->is_active);

        $log = AuditLog::firstWhere('action', AuditAction::ActivityChanged->value);
        $this->assertSame('Design', $log->before['name']);
        $this->assertSame('UX Design', $log->after['name']);
        $this->assertTrue($log->before['is_active']);
        $this->assertFalse($log->after['is_active']);
    }

    public function test_saving_without_changes_writes_no_audit_entry()
    {
        $activity = Activity::factory()->create(['name' => 'Design']);

        $this->actingAs($this->admin())->put(route('activities.update', $activity), [
            'name' => 'Design', 'default_billability' => 'configurable', 'is_active' => true,
        ])->assertRedirect();

        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_name_must_stay_unique_when_renaming()
    {
        Activity::factory()->create(['name' => 'Development']);
        $design = Activity::factory()->create(['name' => 'Design']);

        $this->actingAs($this->admin())->put(route('activities.update', $design), [
            'name' => 'Development', 'default_billability' => 'configurable', 'is_active' => true,
        ])->assertSessionHasErrors('name');
    }

    public function test_legal_holiday_cannot_be_changed_or_deleted()
    {
        $holiday = $this->legalHoliday();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('activities.show', $holiday))->assertOk();

        $this->actingAs($admin)->put(route('activities.update', $holiday), [
            'name' => 'Holiday', 'default_billability' => 'billable', 'is_active' => false,
        ])->assertForbidden();
        $this->actingAs($admin)->delete(route('activities.destroy', $holiday))->assertForbidden();

        $holiday->refresh();
        $this->assertSame('Legal Holiday', $holiday->name);
        $this->assertSame(Billability::NonBillable, $holiday->default_billability);
        $this->assertTrue($holiday->is_active);
    }

    public function test_an_unused_activity_can_be_deleted_permanently_and_it_is_audited()
    {
        $activity = Activity::factory()->create(['name' => 'Workshops']);
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('activities.destroy', $activity))
            ->assertRedirect(route('activities.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->assertModelMissing($activity);

        $log = AuditLog::firstWhere('action', AuditAction::ActivityDeleted->value);
        $this->assertSame('Workshops', $log->before['name']);
        $this->assertNull($log->after);
    }

    public function test_an_activity_with_tracked_time_cannot_be_deleted_permanently()
    {
        $activity = Activity::factory()->create();
        $unused = Activity::factory()->create();
        TimeEntry::factory()->create(['activity_id' => $activity->getKey()]);

        $this->assertFalse($activity->canBeDeletedPermanently());
        $this->assertTrue($unused->canBeDeletedPermanently());

        $this->actingAs($this->admin())->delete(route('activities.destroy', $activity))
            ->assertRedirect(route('activities.show', $activity))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertModelExists($activity);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_activity_pages_show_which_projects_use_it()
    {
        $activity = Activity::factory()->create(['name' => 'Workshops']);
        $acme = Project::factory()->create(['name' => 'Acme']);
        $globex = Project::factory()->create(['name' => 'Globex']);
        $acme->activities()->attach($activity->getKey(), ['is_billable' => false]);
        $globex->activities()->attach($activity->getKey());
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('activities.show', $activity))
            ->assertInertia(fn (Assert $page) => $page
                ->has('projects', 2)
                ->where('projects.0.name', 'Acme')
                ->where('projects.0.billing', 'Non-billable')
                ->where('projects.1.billing', 'Billable'));

        $this->actingAs($admin)->get(route('activities.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.0.name', 'Legal Holiday')
                ->missing('activities.0.projects')
                ->where('activities.1.name', 'Workshops'));
    }
}
