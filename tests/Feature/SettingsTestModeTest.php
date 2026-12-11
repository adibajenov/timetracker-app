<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SettingsTestModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_stores_test_mode_as_on()
    {
        $this->assertDatabaseHas('settings', ['key' => Setting::TEST_MODE, 'value' => '1', 'updated_by' => null]);
        $this->assertTrue(Setting::testMode());

        $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())
            ->get(route('settings.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('settings.test_mode', true));
    }

    public function test_without_a_stored_value_test_mode_is_off()
    {
        Setting::where('key', Setting::TEST_MODE)->delete();

        $this->assertFalse(Setting::testMode());
    }

    public function test_running_the_migration_again_keeps_a_saved_choice()
    {
        Setting::put(Setting::TEST_MODE, '0');

        (require database_path('migrations/'.collect(scandir(database_path('migrations')))->first(fn ($file) => str_ends_with($file, 'seed_test_mode_setting.php'))))->up();

        $this->assertFalse(Setting::testMode());
        $this->assertSame(1, Setting::where('key', Setting::TEST_MODE)->count());
    }

    public function test_the_owner_and_admins_can_switch_it_on_and_off_and_it_is_audited()
    {
        foreach ([UserRole::Owner, UserRole::Admin] as $role) {
            $actor = User::factory()->withRole($role)->create();

            $this->actingAs($actor)->from(route('settings.edit'))
                ->put(route('settings.test-mode'), ['enabled' => false])
                ->assertRedirect(route('settings.edit'));
            $this->assertFalse(Setting::testMode());

            $this->actingAs($actor)->put(route('settings.test-mode'), ['enabled' => true]);
            $this->assertTrue(Setting::testMode());
        }

        $this->assertSame(4, AuditLog::where('action', AuditAction::SettingsChanged)->count());
    }

    public function test_saving_the_same_value_again_writes_no_audit_entry()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $this->actingAs($admin)->put(route('settings.test-mode'), ['enabled' => true]);

        $this->assertSame(0, AuditLog::count());
    }

    public function test_managers_users_and_guests_cannot_change_it()
    {
        foreach ([User::factory()->manager()->create(), User::factory()->create()] as $actor) {
            $this->actingAs($actor)->put(route('settings.test-mode'), ['enabled' => false])->assertForbidden();
        }

        auth()->logout();
        $this->put(route('settings.test-mode'), ['enabled' => false])->assertRedirect(route('login'));

        $this->assertTrue(Setting::testMode());
    }

    public function test_the_value_must_be_a_boolean()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $this->actingAs($admin)->put(route('settings.test-mode'), ['enabled' => 'maybe'])->assertSessionHasErrors('enabled');
        $this->assertTrue(Setting::testMode());
    }
}
