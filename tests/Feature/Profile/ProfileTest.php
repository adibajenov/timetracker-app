<?php

namespace Tests\Feature\Profile;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login()
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_profile_page_is_displayed_with_the_role_and_projects()
    {
        $user = User::factory()->withRole(UserRole::Admin)->manager()->create();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('profile/edit')
                ->where('auth.user.role', 'admin')
                ->where('auth.isManager', true)
                ->where('auth.user.profile_photo_url', null)
                ->has('projects', 2)
                ->where('projects.0.name', 'Internal')
                ->where('projects.0.isManager', false)
                ->where('projects.1.isManager', true)
                ->has('passwordRules'),
            );
    }

    public function test_name_can_be_changed_without_the_password()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('Test User', $user->refresh()->name);
    }

    public function test_changing_the_email_requires_the_current_password()
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'new@example.com',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame('old@example.com', $user->refresh()->email);
    }

    public function test_changing_the_email_with_a_wrong_password_is_rejected()
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'new@example.com',
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame('old@example.com', $user->refresh()->email);
    }

    public function test_email_can_be_changed_with_the_current_password()
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'new@example.com',
                'current_password' => 'password',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('new@example.com', $user->refresh()->email);
    }

    public function test_email_must_be_unique()
    {
        $other = User::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $other->email,
                'current_password' => 'password',
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_role_cannot_be_changed_from_the_profile()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'owner',
            ]);

        $this->assertSame(UserRole::User, $user->refresh()->role);
    }

    public function test_there_is_no_delete_account_option()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete('/profile', ['password' => 'password'])
            ->assertStatus(405);

        $this->assertNotNull($user->fresh());
    }
}
