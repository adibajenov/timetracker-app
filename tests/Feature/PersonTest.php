<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Notifications\PersonInvitation;
use App\Services\PersonInvitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->withRole(UserRole::Admin)->create();
    }

    private function owner(): User
    {
        return User::factory()->withRole(UserRole::Owner)->create();
    }

    public function test_guests_are_sent_to_login_and_plain_users_do_not_get_the_menu()
    {
        $this->get(route('people.index'))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('people.index'))->assertForbidden();
        $this->actingAs($user)->get(route('people.create'))->assertForbidden();
        $this->actingAs($user)->get(route('people.show', $user))->assertForbidden();

        foreach ([$this->admin(), User::factory()->manager()->create()] as $allowed) {
            $this->actingAs($allowed)->get(route('people.index'))->assertOk();
        }
    }

    public function test_people_are_grouped_by_project_and_a_person_on_several_projects_appears_under_each()
    {
        $jane = User::factory()->create(['name' => 'Jane']);
        $john = User::factory()->create(['name' => 'John']);
        Project::factory()->withPeople([$john], [$jane])->create(['name' => 'Acme']);
        Project::factory()->withPeople([$jane])->create(['name' => 'Globex']);

        $this->actingAs($this->admin())->get(route('people.index', ['grouped' => 1]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('people/index')
                ->has('groups', 3)
                ->where('groups.0.name', 'Internal')
                ->where('groups.1.name', 'Acme')
                ->where('groups.1.people.0.name', 'Jane')
                ->where('groups.1.people.0.isManager', true)
                ->where('groups.1.people.1.name', 'John')
                ->where('groups.1.people.1.isManager', false)
                ->where('groups.2.name', 'Globex')
                ->where('groups.2.people.0.name', 'Jane')
                ->where('groups.2.people.0.isManager', false)
                ->where('canCreate', true));
    }

    public function test_a_manager_only_sees_the_people_on_the_projects_they_manage()
    {
        $manager = User::factory()->create();
        $member = User::factory()->create(['name' => 'Member']);
        $outsider = User::factory()->create(['name' => 'Outsider']);
        $mine = Project::factory()->withPeople([$member], [$manager])->create(['name' => 'Mine']);
        Project::factory()->withPeople([$outsider])->create(['name' => 'Theirs']);

        $response = $this->actingAs($manager)->get(route('people.index', ['grouped' => 1]));
        $groups = $response->viewData('page')['props']['groups'];

        $this->assertSame(['Mine'], collect($groups)->pluck('name')->all());
        $this->assertEqualsCanonicalizing([$manager->name, 'Member'], collect($groups[0]['people'])->pluck('name')->all());
        $response->assertInertia(fn (Assert $page) => $page->where('canCreate', false));

        $this->actingAs($manager)->get(route('people.show', $member))->assertOk();
        $this->actingAs($manager)->get(route('people.show', $outsider))->assertNotFound();
    }

    public function test_the_list_can_be_searched_and_filtered_and_hides_deleted_people()
    {
        $jane = User::factory()->create(['name' => 'Jane Doe', 'email' => 'jane@example.com']);
        $john = User::factory()->withRole(UserRole::Admin)->create(['name' => 'John Smith', 'email' => 'john@example.com']);
        $gone = User::factory()->create(['name' => 'Gone Person']);
        Project::factory()->withPeople([$jane, $john, $gone], [$jane])->create(['name' => 'Acme']);
        $gone->delete();

        $names = fn (array $query) => collect(
            $this->actingAs($this->admin())->get(route('people.index', $query + ['grouped' => 1]))->viewData('page')['props']['groups'],
        )->flatMap(fn ($group) => collect($group['people'])->pluck('name'))->unique()->sort()->values()->all();

        $this->assertNotContains('Gone Person', $names([]));
        $this->assertSame(['Jane Doe'], $names(['q' => 'jane@']));
        $this->assertSame(['John Smith'], $names(['q' => 'john@exam']));
        $this->assertSame(['John Smith'], $names(['role' => 'admin', 'project' => Project::where('name', 'Acme')->value('id')]));
        $this->assertSame(['Jane Doe'], $names(['role' => 'manager']));
        $this->assertSame([], $names(['q' => '%']));
    }

    public function test_only_admins_can_add_a_person_and_the_person_gets_an_invitation()
    {
        Notification::fake();
        $admin = $this->admin();
        $acme = Project::factory()->create(['name' => 'Acme']);

        $payload = [
            'name' => 'New Person',
            'email' => 'new@example.com',
            'role' => 'user',
            'assignments' => [['project_id' => $acme->getKey(), 'is_manager' => true]],
        ];

        $this->actingAs(User::factory()->manager()->create())->post(route('people.store'), $payload)->assertForbidden();
        $this->assertNull(User::where('email', 'new@example.com')->first());

        $response = $this->actingAs($admin)->post(route('people.store'), $payload);

        $person = User::where('email', 'new@example.com')->firstOrFail();

        $response->assertRedirect(route('people.show', $person));
        $this->assertSame(UserRole::User, $person->role);
        $this->assertTrue($person->isManagerOf($acme));
        $this->assertTrue(Project::internal()->people()->whereKey($person->getKey())->exists());
        Notification::assertSentTo($person, PersonInvitation::class, fn (PersonInvitation $mail) => str_contains($mail->url, 'invitation/'.$person->getKey()));

        $log = AuditLog::firstWhere('action', AuditAction::PersonAdded->value);
        $this->assertSame($person->getKey(), $log->person_id);
        $this->assertSame('user', $log->after['role']);
        $this->assertSame(['Acme'], $log->after['projects']);
    }

    public function test_adding_validates_the_fields_and_the_owner_role_cannot_be_assigned()
    {
        $existing = User::factory()->create(['email' => 'taken@example.com']);
        User::factory()->create(['email' => 'hidden@example.com'])->delete();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('people.store'), ['name' => 'X', 'email' => 'taken@example.com', 'role' => 'user'])
            ->assertSessionHasErrors(['email' => 'A person with this email already exists.']);
        $this->actingAs($admin)->post(route('people.store'), ['name' => 'X', 'email' => 'hidden@example.com', 'role' => 'user'])
            ->assertSessionHasErrors('email');
        $this->actingAs($admin)->post(route('people.store'), ['name' => 'X', 'email' => 'a@example.com', 'role' => 'owner'])
            ->assertSessionHasErrors('role');
        $this->actingAs($admin)->post(route('people.store'), ['name' => 'X', 'email' => 'a@example.com', 'role' => 'manager'])
            ->assertSessionHasErrors('role');
        $this->actingAs($admin)->post(route('people.store'), [
            'name' => 'X', 'email' => 'a@example.com', 'role' => 'user',
            'assignments' => [['project_id' => Project::internal()->getKey()]],
        ])->assertSessionHasErrors('assignments.0.project_id');

        $this->assertSame(0, User::where('email', 'a@example.com')->count());
        $this->assertNotNull($existing->fresh());
    }

    public function test_an_admin_can_change_name_email_and_role_and_it_is_audited()
    {
        $person = User::factory()->create(['name' => 'Old', 'email' => 'old@example.com']);

        $this->actingAs($this->admin())->put(route('people.update', $person), [
            'name' => 'New', 'email' => 'new@example.com', 'role' => 'admin',
        ])->assertRedirect(route('people.show', $person));

        $person->refresh();
        $this->assertSame('New', $person->name);
        $this->assertSame('new@example.com', $person->email);
        $this->assertSame(UserRole::Admin, $person->role);

        $log = AuditLog::firstWhere('action', AuditAction::PersonChanged->value);
        $this->assertSame('Old', $log->before['name']);
        $this->assertSame('admin', $log->after['role']);
        $this->assertSame($person->getKey(), $log->person_id);
    }

    public function test_managers_cannot_edit_people_and_admins_cannot_edit_the_owner()
    {
        $manager = User::factory()->create();
        $member = User::factory()->create();
        Project::factory()->withPeople([$member], [$manager])->create();
        $owner = $this->owner();
        $payload = ['name' => 'Changed', 'email' => 'changed@example.com', 'role' => 'user'];

        $this->actingAs($manager)->put(route('people.update', $member), $payload)->assertForbidden();
        $this->actingAs($this->admin())->put(route('people.update', $owner), $payload)->assertForbidden();

        $this->actingAs($owner)->put(route('people.update', $owner), ['name' => 'Boss', 'email' => $owner->email, 'role' => 'user'])->assertRedirect();
        $this->assertSame('Boss', $owner->fresh()->name);
        $this->assertSame(UserRole::Owner, $owner->fresh()->role);
    }

    public function test_assignments_can_be_added_flagged_and_removed_by_an_admin()
    {
        $person = User::factory()->create();
        $project = Project::factory()->create(['name' => 'Acme']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('people.assignments.store', $person), ['project_id' => $project->getKey(), 'is_manager' => false])
            ->assertRedirect(route('people.show', $person));
        $this->assertTrue($project->people()->whereKey($person->getKey())->exists());
        $this->assertFalse($person->managesAnyProject());

        $this->actingAs($admin)->put(route('people.assignments.update', [$person, $project]), ['is_manager' => true]);
        $this->assertTrue($person->fresh()->isManagerOf($project));

        $this->actingAs($admin)->delete(route('people.assignments.destroy', [$person, $project]));
        $this->assertFalse($project->people()->whereKey($person->getKey())->exists());
        $this->assertFalse($person->fresh()->managesAnyProject());

        $this->assertSame(3, AuditLog::where('action', AuditAction::AssignmentChanged->value)->count());
        $this->assertSame($person->getKey(), AuditLog::latest('id')->first()->person_id);
    }

    public function test_a_manager_can_add_and_remove_people_on_their_projects_but_not_flag_managers()
    {
        $manager = User::factory()->create();
        $member = User::factory()->create();
        $mine = Project::factory()->withPeople([$member], [$manager])->create();
        $other = Project::factory()->create();

        $this->actingAs($manager)->post(route('people.assignments.store', $member), ['project_id' => $other->getKey()])->assertForbidden();
        $this->actingAs($manager)->put(route('people.assignments.update', [$member, $mine]), ['is_manager' => true])->assertForbidden();
        $this->actingAs($manager)->post(route('people.assignments.store', $member), ['project_id' => $mine->getKey(), 'is_manager' => true])->assertForbidden();
        $this->actingAs($manager)->delete(route('people.assignments.destroy', [$member, $mine]))->assertRedirect();

        $this->assertFalse($mine->people()->whereKey($member->getKey())->exists());
        $this->assertTrue($mine->people()->whereKey($manager->getKey())->exists());
    }

    public function test_internal_assignment_cannot_be_removed()
    {
        $person = User::factory()->create();

        $this->actingAs($this->admin())->delete(route('people.assignments.destroy', [$person, Project::internal()]))->assertForbidden();

        $this->assertTrue(Project::internal()->people()->whereKey($person->getKey())->exists());
    }

    public function test_the_person_page_lists_assignments_and_what_can_still_be_added()
    {
        $person = User::factory()->create();
        $acme = Project::factory()->withPeople([], [$person])->create(['name' => 'Acme']);
        Project::factory()->create(['name' => 'Globex']);

        $this->actingAs($this->admin())->get(route('people.show', $person))
            ->assertInertia(fn (Assert $page) => $page
                ->component('people/show')
                ->has('assignments', 2)
                ->where('assignments.0.name', 'Internal')
                ->where('assignments.0.canRemove', false)
                ->where('assignments.1.isManager', true)
                ->has('projectsToAdd', 1)
                ->where('projectsToAdd.0.name', 'Globex')
                ->where('can.delete', false)
                ->where('can.sendInvitation', true));
    }

    public function test_an_invitation_link_lets_the_person_set_a_password_once()
    {
        Notification::fake();
        $person = User::factory()->create(['password' => Hash::make('random-old')]);
        $url = app(PersonInvitations::class)->url($person);

        $page = $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/reset-password')
            ->where('linkValid', true)
            ->where('email', $person->email));
        $submitUrl = $page->viewData('page')['props']['submitUrl'];
        $this->assertStringContainsString('signature=', $submitUrl);

        $this->post($submitUrl, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($submitUrl, ['password' => 'a-long-password', 'password_confirmation' => 'different'])->assertSessionHasErrors('password');

        $this->post($submitUrl, ['password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('a-long-password', $person->fresh()->password));
        $this->assertGuest();

        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('linkValid', false)->where('submitUrl', null));
        $this->post($submitUrl, ['password' => 'another-password', 'password_confirmation' => 'another-password'])->assertForbidden();
        $this->assertTrue(Hash::check('a-long-password', $person->fresh()->password));
    }

    public function test_an_invitation_link_expires_after_seven_days_and_cannot_be_tampered_with()
    {
        $person = User::factory()->create();
        $url = app(PersonInvitations::class)->url($person);

        $this->travel(6)->days();
        $this->get($url)->assertOk();

        $this->travel(2)->days();
        $this->get($url)->assertForbidden();
        $this->post($url, ['password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])->assertForbidden();

        $this->travelBack();
        $this->get($url.'x')->assertForbidden();
    }

    public function test_an_admin_can_email_a_fresh_setup_link_but_a_manager_cannot()
    {
        Notification::fake();
        $manager = User::factory()->create();
        $member = User::factory()->create();
        Project::factory()->withPeople([$member], [$manager])->create();

        $this->actingAs($manager)->post(route('people.invitation', $member))->assertForbidden();
        Notification::assertNothingSent();

        $this->actingAs($this->admin())->post(route('people.invitation', $member))->assertRedirect(route('people.show', $member));
        Notification::assertSentToTimes($member, PersonInvitation::class, 1);
    }

    public function test_only_the_owner_can_delete_a_person_and_the_person_can_no_longer_sign_in()
    {
        $person = User::factory()->create(['email' => 'gone@example.com', 'password' => Hash::make('pass-word-1')]);
        $project = Project::factory()->withPeople([$person])->create();

        $this->actingAs($this->admin())->delete(route('people.destroy', $person))->assertForbidden();
        $this->assertNotSoftDeleted($person);

        $owner = $this->owner();
        $this->actingAs($owner)->delete(route('people.destroy', $person))->assertRedirect(route('people.index'));

        $this->assertSoftDeleted($person);
        $this->assertNotNull(AuditLog::firstWhere('action', AuditAction::PersonDeleted->value));
        $this->assertSame(0, $project->people()->count());

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'gone@example.com', 'password' => 'pass-word-1']);
        $this->assertGuest();

        $this->actingAs($owner)->post(route('people.store'), ['name' => 'Again', 'email' => 'gone@example.com', 'role' => 'user'])
            ->assertSessionHasErrors('email');
    }

    public function test_the_owner_cannot_delete_themselves_or_another_owner()
    {
        $owner = $this->owner();

        $this->actingAs($owner)->delete(route('people.destroy', $owner))->assertForbidden();
        $this->actingAs($owner)->delete(route('people.force-destroy', $owner))->assertForbidden();

        $this->assertNotSoftDeleted($owner);
    }

    public function test_a_person_without_time_can_be_deleted_permanently_and_their_email_is_freed()
    {
        $person = User::factory()->create(['name' => 'Temp', 'email' => 'temp@example.com']);
        $owner = $this->owner();

        $this->actingAs($owner)->delete(route('people.force-destroy', $person))->assertRedirect(route('people.index'));

        $this->assertModelMissing($person);

        $log = AuditLog::firstWhere('action', AuditAction::PersonDeletedPermanently->value);
        $this->assertSame('Temp', $log->before['name']);
        $this->assertNull($log->person_id);

        $this->actingAs($owner)->post(route('people.store'), ['name' => 'Temp', 'email' => 'temp@example.com', 'role' => 'user'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_person_with_logged_time_cannot_be_deleted_permanently()
    {
        $person = User::factory()->create();
        TimeEntry::factory()->create(['user_id' => $person->getKey()]);

        $this->assertFalse($person->canBeDeletedPermanently());

        $this->actingAs($this->owner())->delete(route('people.force-destroy', $person))
            ->assertRedirect(route('people.show', $person))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertModelExists($person);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_deleted_people_still_show_by_name_in_the_audit_log()
    {
        $person = User::factory()->create(['name' => 'Vanished']);
        $owner = $this->owner();

        $this->actingAs($owner)->put(route('people.update', $person), ['name' => 'Vanished', 'email' => 'v@example.com', 'role' => 'user']);
        $person->delete();

        $this->assertSame('Vanished', AuditLog::first()->person->name);
    }

    public function test_the_list_shows_everyone_in_one_flat_list_by_default_without_a_projects_column()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Ann Admin']);
        $jane = User::factory()->create(['name' => 'Jane', 'email' => 'jane@example.com']);
        $john = User::factory()->create(['name' => 'John', 'email' => 'john@example.com']);
        User::factory()->create(['name' => 'Gone'])->delete();
        Project::factory()->withPeople([$john], [$jane])->create(['name' => 'Acme']);
        Project::factory()->withPeople([$jane])->create(['name' => 'Globex']);

        $response = $this->actingAs($admin)->get(route('people.index'));
        $people = collect($response->viewData('page')['props']['people'])->keyBy('name');

        $response->assertInertia(fn (Assert $page) => $page->component('people/index')->missing('groups')->where('filters.grouped', false));
        $this->assertSame(['Ann Admin', 'Jane', 'John'], $people->keys()->all());
        $this->assertSame(['id', 'name', 'email', 'photoUrl', 'role', 'canOpen'], array_keys($people['Jane']));
    }

    public function test_the_flat_list_is_limited_for_managers_and_sorted_by_name()
    {
        $manager = User::factory()->create(['name' => 'Mia Manager']);
        $member = User::factory()->create(['name' => 'Adam Member']);
        $outsider = User::factory()->create(['name' => 'Olga Outsider']);
        Project::factory()->withPeople([$member], [$manager])->create();
        Project::factory()->withPeople([$outsider])->create();

        $names = collect($this->actingAs($manager)->get(route('people.index'))->viewData('page')['props']['people'])->pluck('name')->all();

        $this->assertSame(['Adam Member', 'Mia Manager'], $names);
    }

    public function test_several_projects_and_several_roles_can_be_chosen_at_once()
    {
        $viewer = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Zed Admin']);
        $acme = Project::factory()->create(['name' => 'Acme']);
        $globex = Project::factory()->create(['name' => 'Globex']);
        $initech = Project::factory()->create(['name' => 'Initech']);
        $ann = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Ann']);
        $bob = User::factory()->create(['name' => 'Bob']);
        $cleo = User::factory()->create(['name' => 'Cleo']);
        $dan = User::factory()->create(['name' => 'Dan']);
        $acme->people()->attach([$ann->getKey() => ['is_manager' => false], $bob->getKey() => ['is_manager' => false]]);
        $globex->people()->attach([$cleo->getKey() => ['is_manager' => true]]);
        $initech->people()->attach([$dan->getKey() => ['is_manager' => false]]);

        $names = fn (array $query) => collect($this->actingAs($viewer)->get(route('people.index', $query))->viewData('page')['props']['people'])->pluck('name')->all();

        $this->assertSame(['Ann', 'Bob', 'Cleo'], $names(['project' => [$acme->getKey(), $globex->getKey()]]));
        $this->assertSame(['Dan'], $names(['project' => [$initech->getKey()]]));
        $this->assertSame(['Ann', 'Zed Admin'], $names(['role' => ['admin']]));
        $this->assertSame(['Bob', 'Cleo', 'Dan'], $names(['role' => ['user']]));
        $this->assertSame(['Ann', 'Cleo', 'Zed Admin'], $names(['role' => ['admin', 'manager']]));
        $this->assertSame(['Bob', 'Cleo'], $names(['project' => [$acme->getKey(), $globex->getKey()], 'role' => ['user', 'manager']]));
        $this->assertSame(['Bob'], $names(['project' => [$acme->getKey(), $globex->getKey()], 'role' => ['user'], 'q' => 'bob']));
    }

    public function test_a_single_project_or_role_in_the_address_still_works_and_the_choices_are_returned()
    {
        $project = Project::factory()->create(['name' => 'Acme']);

        $this->actingAs($this->admin())->get('/people?project='.$project->getKey().'&role=admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.project', [(string) $project->getKey()])
                ->where('filters.role', ['admin']));

        $this->actingAs($this->admin())->get(route('people.index', ['role' => ['nonsense']]))->assertSessionHasErrors('role.0');
    }
}
