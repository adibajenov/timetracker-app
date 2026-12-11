<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\TestEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SettingsTestEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_and_admins_can_send_a_test_email()
    {
        Notification::fake();

        foreach ([UserRole::Owner, UserRole::Admin] as $role) {
            $actor = User::factory()->withRole($role)->create();

            $this->actingAs($actor)->from(route('settings.edit'))
                ->post(route('settings.test-email'), ['email' => 'me@example.com'])
                ->assertRedirect(route('settings.edit'));
        }

        Notification::assertSentOnDemandTimes(TestEmail::class, 2);
        Notification::assertSentOnDemand(TestEmail::class, fn ($notification, $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'me@example.com');
    }

    public function test_managers_and_users_cannot_send_it()
    {
        Notification::fake();

        foreach ([User::factory()->manager()->create(), User::factory()->create()] as $actor) {
            $this->actingAs($actor)->post(route('settings.test-email'), ['email' => 'me@example.com'])->assertForbidden();
        }

        Notification::assertNothingSent();
    }

    public function test_guests_are_sent_to_login()
    {
        $this->post(route('settings.test-email'), ['email' => 'me@example.com'])->assertRedirect(route('login'));
    }

    public function test_the_address_is_required_and_must_be_valid()
    {
        Notification::fake();
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        foreach ([null, 'not-an-email'] as $value) {
            $this->actingAs($admin)->post(route('settings.test-email'), ['email' => $value])->assertSessionHasErrors('email');
        }

        Notification::assertNothingSent();
    }

    public function test_a_delivery_failure_is_reported_without_an_error_page()
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $this->actingAs($admin)->from(route('settings.edit'))
            ->post(route('settings.test-email'), ['email' => 'me@example.com'])
            ->assertRedirect(route('settings.edit'));
    }
}
