<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_an_unknown_email_gets_the_same_confirmation_and_no_email()
    {
        Notification::fake();

        $known = User::factory()->create();

        $sent = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $known->email]);
        $unknown = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'nobody@example.com']);

        $sent->assertSessionHasNoErrors();
        $unknown->assertSessionHasNoErrors();
        $this->assertSame(
            'If that email is registered, we have sent a reset link.',
            $unknown->getSession()->get('status'),
        );
        $this->assertSame($sent->getSession()->get('status'), $unknown->getSession()->get('status'));
        Notification::assertSentToTimes($known, ResetPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_requesting_a_link_again_straight_away_looks_the_same()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);
        $again = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email]);

        $again->assertSessionHasNoErrors();
        $this->assertSame(
            'If that email is registered, we have sent a reset link.',
            $again->getSession()->get('status'),
        );
    }

    public function test_reset_link_requests_are_rate_limited()
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('password.email'), ['email' => "person{$attempt}@example.com"])
                ->assertSessionHasNoErrors();
        }

        $this->post(route('password.email'), ['email' => 'person5@example.com'])
            ->assertTooManyRequests();
    }

    public function test_reset_links_expire_after_60_minutes()
    {
        $this->assertSame(60, config('auth.passwords.users.expire'));
    }

    public function test_the_reset_screen_marks_a_valid_link()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->get(route('password.reset', ['token' => $notification->token, 'email' => $user->email]))
                ->assertInertia(fn (Assert $page) => $page
                    ->component('auth/reset-password')
                    ->where('linkValid', true)
                    ->where('email', $user->email),
                );

            return true;
        });
    }

    public function test_the_reset_screen_marks_an_invalid_or_forged_link()
    {
        $user = User::factory()->create();

        $this->get(route('password.reset', ['token' => 'forged-token', 'email' => $user->email]))
            ->assertInertia(fn (Assert $page) => $page->where('linkValid', false));

        $this->get(route('password.reset', ['token' => 'forged-token', 'email' => 'nobody@example.com']))
            ->assertInertia(fn (Assert $page) => $page->where('linkValid', false));
    }

    public function test_the_reset_screen_marks_a_used_link_as_invalid()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ])->assertSessionHasNoErrors();

            $this->get(route('password.reset', ['token' => $notification->token, 'email' => $user->email]))
                ->assertInertia(fn (Assert $page) => $page->where('linkValid', false));

            return true;
        });
    }

    public function test_the_new_password_needs_at_least_8_characters()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'short',
                'password_confirmation' => 'short',
            ])->assertSessionHasErrors('password');

            return true;
        });
    }
}
