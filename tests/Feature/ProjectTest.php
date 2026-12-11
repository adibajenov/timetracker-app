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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->withRole(UserRole::Admin)->create();
    }

    public function test_internal_exists_and_everyone_is_assigned_to_it_automatically()
    {
        $internal = Project::internal();

        $this->assertTrue($internal->is_system);

        $person = User::factory()->create();

        $this->assertTrue($internal->people()->whereKey($person->getKey())->exists());
        $this->assertFalse($internal->managers()->exists());
    }

    public function test_guests_are_sent_to_login()
    {
        $this->get(route('projects.index'))->assertRedirect(route('login'));
        $this->post(route('projects.store'), [])->assertRedirect(route('login'));
    }

    public function test_the_list_is_limited_to_what_each_person_may_see()
    {
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $acme = Project::factory()->withPeople([$member], [$manager])->create(['name' => 'Acme']);
        Project::factory()->subProjectOf($acme)->create(['name' => 'Phase 1']);
        Project::factory()->create(['name' => 'Secret']);
        Project::factory()->create(['name' => 'Gone'])->delete();

        $names = fn (User $person) => collect(
            $this->actingAs($person)->get(route('projects.index'))->assertOk()->viewData('page')['props']['projects'],
        )->pluck('name')->all();

        $this->assertSame(['Internal', 'Acme', 'Secret'], $names($this->admin()));
        $this->assertSame(['Internal', 'Acme'], $names($manager));
        $this->assertSame(['Internal', 'Acme'], $names($member));
        $this->assertSame(['Internal'], $names($stranger));
    }

    public function test_the_list_shows_sub_projects_nested_and_the_counts_without_an_activities_column()
    {
        $manager = User::factory()->create(['name' => 'Jane']);
        $project = Project::factory()->withPeople([User::factory()->create()], [$manager])->create(['name' => 'Acme']);
        Project::factory()->subProjectOf($project)->create(['name' => 'Phase 1']);
        $this->actingAs($this->admin())->get(route('projects.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/index')
                ->where('projects.1.name', 'Acme')
                ->where('projects.1.managers.0.name', 'Jane')
                ->where('projects.1.managers.0.canOpen', true)
                ->where('projects.1.people', 2)
                ->where('projects.1.subProjectCount', 1)
                ->missing('projects.1.activities')
                ->where('projects.1.subProjects.0.name', 'Phase 1')
                ->where('canCreate', true));
    }

    public function test_the_list_can_be_searched_and_filtered()
    {
        $jane = User::factory()->create(['name' => 'Jane']);
        $acme = Project::factory()->withPeople([], [$jane])->create(['name' => 'Acme']);
        Project::factory()->subProjectOf($acme)->create(['name' => 'Maintenance']);
        Project::factory()->inactive()->create(['name' => 'Initech']);

        $names = fn (array $query) => collect(
            $this->actingAs($this->admin())->get(route('projects.index', $query))->viewData('page')['props']['projects'],
        )->pluck('name')->all();

        $this->assertSame(['Initech'], $names(['q' => 'init']));
        $this->assertSame(['Acme'], $names(['q' => 'maint']));
        $this->assertSame(['Initech'], $names(['status' => 'inactive']));
        $this->assertSame(['Internal', 'Acme'], $names(['status' => 'active']));
        $this->assertSame(['Acme'], $names(['manager' => $jane->getKey()]));
        $this->assertSame([], $names(['q' => '%']));
    }

    public function test_only_the_owner_and_admins_can_add_a_project()
    {
        $payload = ['name' => 'Acme', 'is_active' => true];

        foreach ([User::factory()->manager()->create(), User::factory()->create()] as $person) {
            $this->actingAs($person)->get(route('projects.create'))->assertForbidden();
            $this->actingAs($person)->post(route('projects.store'), $payload)->assertForbidden();
        }

        $this->assertSame(0, Project::where('name', 'Acme')->count());

        foreach ([UserRole::Owner, UserRole::Admin] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())->get(route('projects.create'))->assertOk();
        }
    }

    public function test_adding_a_project_with_managers_people_and_activities()
    {
        $admin = $this->admin();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $activity = Activity::factory()->create();

        $response = $this->actingAs($admin)->post(route('projects.store'), [
            'name' => 'Acme',
            'is_active' => true,
            'managers' => [$manager->getKey()],
            'people' => [$member->getKey(), $manager->getKey()],
            'activities' => [$activity->getKey()],
        ]);

        $project = Project::where('name', 'Acme')->firstOrFail();

        $response->assertRedirect(route('projects.show', $project));
        $response->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertSame([$manager->getKey()], $project->managers()->pluck('users.id')->all());
        $this->assertSame(2, $project->people()->count());
        $this->assertSame([$activity->getKey()], $project->activities()->pluck('activities.id')->all());
        $this->assertTrue($manager->fresh()->managesAnyProject());

        $log = AuditLog::firstWhere('action', AuditAction::ProjectAdded->value);
        $this->assertSame('Acme', $log->subject_summary);
        $this->assertSame($admin->getKey(), $log->actor_id);
    }

    public function test_adding_validates_the_name_and_the_activities()
    {
        Project::factory()->create(['name' => 'Acme']);
        $admin = $this->admin();
        $holiday = Activity::where('is_system', true)->first();

        $this->actingAs($admin)->post(route('projects.store'), ['name' => 'Acme', 'is_active' => true])
            ->assertSessionHasErrors(['name' => 'A project with this name already exists.']);
        $this->actingAs($admin)->post(route('projects.store'), ['name' => '', 'is_active' => true])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('projects.store'), [
            'name' => 'Other', 'is_active' => true, 'activities' => [$holiday->getKey()],
        ])->assertSessionHasErrors('activities.0');
    }

    public function test_a_name_can_be_reused_after_the_project_was_deleted()
    {
        Project::factory()->create(['name' => 'Acme'])->delete();

        $this->actingAs($this->admin())->post(route('projects.store'), ['name' => 'Acme', 'is_active' => true])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Project::where('name', 'Acme')->count());
    }

    public function test_admins_and_the_projects_managers_can_open_it_but_nobody_else()
    {
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $other = User::factory()->manager()->create();
        $project = Project::factory()->withPeople([$member], [$manager])->create();

        $this->actingAs($this->admin())->get(route('projects.show', $project))->assertOk();
        $this->actingAs($manager)->get(route('projects.show', $project))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/show')
                ->where('can.update', true)
                ->where('can.manageManagers', false)
                ->where('can.managePeople', true)
                ->where('can.delete', false));

        $this->actingAs($member)->get(route('projects.show', $project))->assertForbidden();
        $this->actingAs($other)->get(route('projects.show', $project))->assertNotFound();
    }

    public function test_the_name_and_active_switch_can_be_changed_and_the_change_is_audited()
    {
        $manager = User::factory()->create();
        $project = Project::factory()->withPeople([], [$manager])->create(['name' => 'Acme']);

        $this->actingAs($manager)->put(route('projects.update', $project), ['name' => 'Acme Web', 'is_active' => false])
            ->assertRedirect(route('projects.show', $project));

        $project->refresh();
        $this->assertSame('Acme Web', $project->name);
        $this->assertFalse($project->is_active);

        $log = AuditLog::firstWhere('action', AuditAction::ProjectChanged->value);
        $this->assertSame('Acme', $log->before['name']);
        $this->assertSame('Acme Web', $log->after['name']);

        $this->actingAs($manager)->put(route('projects.update', $project), ['name' => 'Acme Web', 'is_active' => false]);
        $this->assertSame(1, AuditLog::where('action', AuditAction::ProjectChanged->value)->count());
    }

    public function test_a_manager_cannot_change_another_project_and_internal_is_locked()
    {
        $manager = User::factory()->create();
        $mine = Project::factory()->withPeople([], [$manager])->create();
        $other = Project::factory()->create(['name' => 'Other']);

        $this->actingAs($manager)->put(route('projects.update', $other), ['name' => 'X', 'is_active' => true])->assertForbidden();
        $this->actingAs($this->admin())->put(route('projects.update', Project::internal()), ['name' => 'X', 'is_active' => false])->assertForbidden();
        $this->actingAs($this->admin())->delete(route('projects.destroy', Project::internal()))->assertForbidden();
        $this->actingAs($manager)->delete(route('projects.destroy', $mine))->assertForbidden();

        $this->assertSame('Other', $other->fresh()->name);
        $this->assertSame('Internal', Project::internal()->name);
    }

    public function test_only_admins_change_the_managers_list_and_a_manager_can_add_people()
    {
        $manager = User::factory()->create();
        $newcomer = User::factory()->create();
        $project = Project::factory()->withPeople([], [$manager])->create();

        $this->actingAs($manager)->post(route('projects.managers.store', $project), ['user_id' => $newcomer->getKey()])->assertForbidden();
        $this->actingAs($manager)->delete(route('projects.managers.destroy', [$project, $manager]))->assertForbidden();

        $this->actingAs($manager)->post(route('projects.people.store', $project), ['user_id' => $newcomer->getKey()])
            ->assertRedirect(route('projects.show', $project));
        $this->assertTrue($project->people()->whereKey($newcomer->getKey())->exists());
        $this->assertFalse($newcomer->fresh()->managesAnyProject());

        $this->actingAs($this->admin())->post(route('projects.managers.store', $project), ['user_id' => $newcomer->getKey()])
            ->assertRedirect(route('projects.show', $project));
        $this->assertTrue($newcomer->fresh()->isManagerOf($project));
        $this->assertSame(1, $project->people()->whereKey($newcomer->getKey())->count());

        $this->actingAs($this->admin())->delete(route('projects.managers.destroy', [$project, $newcomer]));
        $this->assertFalse($newcomer->fresh()->managesAnyProject());
        $this->assertTrue($project->people()->whereKey($newcomer->getKey())->exists());

        $this->assertSame(3, AuditLog::where('action', AuditAction::AssignmentChanged->value)->count());
        $this->assertSame($newcomer->getKey(), AuditLog::latest('id')->first()->person_id);
    }

    public function test_removing_a_person_also_removes_their_manager_flag_and_internal_people_are_locked()
    {
        $manager = User::factory()->create();
        $project = Project::factory()->withPeople([], [$manager])->create();

        $this->actingAs($this->admin())->delete(route('projects.people.destroy', [$project, $manager]));

        $this->assertFalse($project->people()->whereKey($manager->getKey())->exists());
        $this->assertFalse($manager->fresh()->managesAnyProject());

        $internal = Project::internal();
        $this->actingAs($this->admin())->delete(route('projects.people.destroy', [$internal, $manager]))->assertForbidden();
        $this->actingAs($this->admin())->post(route('projects.people.store', $internal), ['user_id' => $manager->getKey()])->assertForbidden();
        $this->assertTrue($internal->people()->whereKey($manager->getKey())->exists());
    }

    public function test_sub_projects_can_be_added_renamed_and_deleted_by_the_projects_manager()
    {
        $manager = User::factory()->create();
        $project = Project::factory()->withPeople([], [$manager])->create(['name' => 'Acme']);

        $this->actingAs($manager)->post(route('projects.sub-projects.store', $project), ['name' => 'Phase 1'])
            ->assertRedirect(route('projects.show', $project));

        $sub = $project->subProjects()->firstOrFail();
        $this->assertTrue($sub->is_active);

        $this->actingAs($manager)->get(route('projects.sub-projects.show', [$project, $sub]))->assertOk();
        $this->actingAs($manager)->put(route('projects.sub-projects.update', [$project, $sub]), ['name' => 'Phase 2', 'is_active' => false]);
        $this->assertSame('Phase 2', $sub->fresh()->name);
        $this->assertFalse($sub->fresh()->is_active);

        $this->actingAs($manager)->post(route('projects.sub-projects.store', $project), ['name' => 'Phase 2'])
            ->assertSessionHasErrors('name');

        $this->actingAs($manager)->delete(route('projects.sub-projects.destroy', [$project, $sub]));
        $this->assertSoftDeleted($sub);

        $this->assertSame('Acme › Phase 1', AuditLog::firstWhere('action', AuditAction::ProjectAdded->value)->subject_summary);
        $this->assertNotNull(AuditLog::firstWhere('action', AuditAction::ProjectDeleted->value));
    }

    public function test_sub_projects_are_blocked_for_others_and_for_wrong_parents()
    {
        $member = User::factory()->create();
        $project = Project::factory()->withPeople([$member])->create();
        $sub = Project::factory()->subProjectOf($project)->create();
        $other = Project::factory()->create();

        $this->actingAs($member)->post(route('projects.sub-projects.store', $project), ['name' => 'X'])->assertForbidden();
        $this->actingAs($member)->post(route('projects.sub-projects.store', Project::internal()), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->admin())->get(route('projects.sub-projects.show', [$other, $sub]))->assertNotFound();
        $this->actingAs($this->admin())->post(route('projects.sub-projects.store', $sub), ['name' => 'X'])->assertForbidden();
    }

    public function test_only_admins_manage_the_sub_projects_of_internal()
    {
        $manager = User::factory()->create();
        Project::factory()->withPeople([], [$manager])->create();
        $admin = $this->admin();
        $internal = Project::internal();

        $this->actingAs($manager)->post(route('projects.sub-projects.store', $internal), ['name' => 'Training'])->assertForbidden();

        $this->actingAs($admin)->post(route('projects.sub-projects.store', $internal), ['name' => 'Training'])->assertRedirect();
        $sub = $internal->subProjects()->firstOrFail();

        $this->actingAs($admin)->get(route('projects.show', $internal))
            ->assertInertia(fn ($page) => $page->where('subProjects.0.name', 'Training')->where('can.manageSubProjects', true));

        $this->actingAs($admin)->put(route('projects.sub-projects.update', [$internal, $sub]), ['name' => 'Learning', 'is_active' => true])->assertRedirect();
        $this->assertSame('Learning', $sub->fresh()->name);

        $this->actingAs($manager)->delete(route('projects.sub-projects.destroy', [$internal, $sub]))->assertForbidden();
        $this->actingAs($admin)->delete(route('projects.sub-projects.destroy', [$internal, $sub]));
        $this->assertSoftDeleted($sub);
    }

    public function test_activities_can_be_enabled_with_a_billing_choice_and_legal_holiday_stays_on()
    {
        $manager = User::factory()->create();
        $project = Project::factory()->withPeople([], [$manager])->create();
        $development = Activity::factory()->create(['name' => 'Development']);
        $vacation = Activity::factory()->withBillability(Billability::NonBillable)->create(['name' => 'Vacation']);
        $design = Activity::factory()->create(['name' => 'Design']);

        $this->actingAs($manager)->put(route('projects.activities.update', $project), [
            'enabled' => [$development->getKey(), $vacation->getKey()],
            'billing' => [$development->getKey() => 'non_billable', $vacation->getKey() => 'billable'],
        ])->assertRedirect(route('projects.show', $project));

        $enabled = $project->activities()->get()->keyBy('name');
        $this->assertSame(['Development', 'Vacation'], $enabled->keys()->sort()->values()->all());
        $this->assertFalse((bool) $enabled['Development']->pivot->is_billable);
        $this->assertNotNull($enabled['Development']->pivot->is_billable);
        $this->assertNull($enabled['Vacation']->pivot->is_billable);

        $names = $project->enabledActivities()->orderBy('name')->pluck('name')->all();
        $this->assertSame(['Development', 'Legal Holiday', 'Vacation'], $names);
        $this->assertNotContains('Design', $names);

        $log = AuditLog::firstWhere('action', AuditAction::ProjectChanged->value);
        $this->assertSame([], $log->before['activities']);
        $this->assertSame(['Development (Non-billable)', 'Vacation (Non-billable)'], $log->after['activities']);

        $this->actingAs($manager)->put(route('projects.activities.update', $project), ['enabled' => [$design->getKey()]]);
        $this->assertSame(['Design'], $project->activities()->pluck('name')->all());
    }

    public function test_only_admins_change_the_activities_of_internal_and_legal_holiday_cannot_be_chosen()
    {
        $manager = User::factory()->manager()->create();
        $activity = Activity::factory()->create();
        $holiday = Activity::where('is_system', true)->first();
        $internal = Project::internal();

        $this->actingAs($manager)->put(route('projects.activities.update', $internal), ['enabled' => [$activity->getKey()]])->assertForbidden();
        $this->actingAs($this->admin())->put(route('projects.activities.update', $internal), ['enabled' => [$activity->getKey()]])->assertRedirect();
        $this->assertSame(1, $internal->activities()->count());

        $this->actingAs($this->admin())->put(route('projects.activities.update', $internal), ['enabled' => [$holiday->getKey()]])
            ->assertSessionHasErrors('enabled.0');
    }

    public function test_deleting_hides_the_project_and_its_sub_projects()
    {
        $admin = $this->admin();
        $project = Project::factory()->create();
        $sub = Project::factory()->subProjectOf($project)->create();

        $this->actingAs($admin)->delete(route('projects.destroy', $project))->assertRedirect(route('projects.index'));

        $this->assertSoftDeleted($project);
        $this->assertSoftDeleted($sub);
        $this->actingAs($admin)->get(route('projects.show', $project))->assertNotFound();
        $this->assertNotNull(AuditLog::firstWhere('action', AuditAction::ProjectDeleted->value));
    }

    public function test_an_unused_project_can_be_deleted_permanently_with_a_snapshot()
    {
        $admin = $this->admin();
        $manager = User::factory()->create(['name' => 'Jane']);
        $project = Project::factory()->withPeople([], [$manager])->create(['name' => 'Acme']);
        Project::factory()->subProjectOf($project)->create(['name' => 'Phase 1']);
        $project->activities()->attach(Activity::factory()->create(['name' => 'Design'])->getKey());

        $this->actingAs($admin)->delete(route('projects.force-destroy', $project))->assertRedirect(route('projects.index'));

        $this->assertModelMissing($project);
        $this->assertSame(0, Project::withTrashed()->where('name', 'Phase 1')->count());
        $this->assertSame(0, DB::table('project_user')->where('project_id', $project->getKey())->count());

        $log = AuditLog::firstWhere('action', AuditAction::ProjectDeletedPermanently->value);
        $this->assertSame(['Jane'], $log->before['managers']);
        $this->assertSame(['Phase 1'], $log->before['sub_projects']);
        $this->assertSame(['Design'], $log->before['activities']);
    }

    public function test_a_project_with_tracked_time_cannot_be_deleted_permanently()
    {
        $project = Project::factory()->create();
        $sub = Project::factory()->subProjectOf($project)->create();
        $unused = Project::factory()->create();
        TimeEntry::factory()->create(['project_id' => $sub->getKey()]);

        $this->assertFalse($project->canBeDeletedPermanently());
        $this->assertFalse($sub->canBeDeletedPermanently());
        $this->assertTrue($unused->canBeDeletedPermanently());

        $this->actingAs($this->admin())->delete(route('projects.force-destroy', $project))
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertModelExists($project);
        $this->assertModelExists($sub);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_internal_cannot_be_deleted_permanently()
    {
        $this->actingAs($this->admin())->delete(route('projects.force-destroy', Project::internal()))->assertForbidden();

        $this->assertModelExists(Project::internal());
    }

    public function test_activities_show_where_they_are_used_and_people_see_only_their_projects_activities()
    {
        $member = User::factory()->create();
        $mine = Project::factory()->withPeople([$member])->create();
        $other = Project::factory()->create();
        $used = Activity::factory()->create(['name' => 'Development']);
        $hidden = Activity::factory()->create(['name' => 'Secret work']);
        $mine->activities()->attach($used->getKey());
        $other->activities()->attach($hidden->getKey());

        $names = collect($this->actingAs($member)->get(route('activities.index'))->viewData('page')['props']['activities'])->pluck('name')->all();

        $this->assertSame(['Development', 'Legal Holiday'], $names);
    }
}
