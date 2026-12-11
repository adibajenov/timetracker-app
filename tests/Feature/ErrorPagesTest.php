<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_address_that_does_not_exist_shows_the_page_not_found_page_to_visitors()
    {
        $this->get('/no/such/page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('errors/404')
                ->where('status', 404)
                ->where('auth.user', null));
    }

    public function test_signed_in_people_get_the_same_page_with_their_menu_data()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/no/such/page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('errors/404')
                ->where('auth.user.id', $user->getKey()));
    }

    public function test_a_page_the_role_does_not_permit_shows_the_not_allowed_page()
    {
        $user = User::factory()->create();

        foreach (['settings', 'settings/audit-log', 'people', 'projects/create', 'month-approval'] as $path) {
            $this->actingAs($user)->get('/'.$path)
                ->assertForbidden()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('errors/403')
                    ->where('status', 403)
                    ->where('auth.user.id', $user->getKey()));
        }
    }

    public function test_a_manager_opening_a_project_or_person_outside_their_scope_gets_not_found()
    {
        $manager = User::factory()->manager()->create();
        $stranger = User::factory()->create();
        $project = Project::factory()->withPeople([$stranger])->create();

        $this->actingAs($manager)->get(route('projects.show', $project))->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('errors/404'));
        $this->actingAs($manager)->get(route('people.show', $stranger))->assertNotFound();
        $this->actingAs($manager)->get(route('month-approval.show', [$stranger, '2020-01']))->assertNotFound();
    }

    public function test_a_plain_user_opening_a_project_or_person_page_is_not_allowed()
    {
        $user = User::factory()->create();
        $project = Project::factory()->withPeople([$user])->create();

        $this->actingAs($user)->get(route('projects.show', $project))->assertForbidden();
        $this->actingAs($user)->get(route('people.show', $user))->assertForbidden();
    }

    public function test_a_deleted_project_is_not_found()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $project = Project::factory()->create();
        $project->delete();

        $this->actingAs($admin)->get(route('projects.show', $project))->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('errors/404'));
    }

    public function test_navigating_with_the_client_gets_the_error_page_as_an_inertia_response()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/settings', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())]);

        $response->assertForbidden();
        $this->assertSame('true', $response->headers->get('X-Inertia'));
        $this->assertSame('errors/403', $response->json('component'));
    }

    public function test_requests_that_expect_json_still_get_json()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/settings')->assertForbidden()->assertJsonMissingPath('component');
        $this->getJson('/no/such/page')->assertNotFound()->assertJsonMissingPath('component');
    }
}
