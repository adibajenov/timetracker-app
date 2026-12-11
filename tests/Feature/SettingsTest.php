<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = Setting::HIGH_DAILY_HOURS_THRESHOLD;

    private function save(mixed $value, UserRole $role = UserRole::Admin, ?User $actor = null)
    {
        return $this->actingAs($actor ?? User::factory()->withRole($role)->create())
            ->from(route('settings.edit'))
            ->put(route('settings.update'), [self::KEY => $value]);
    }

    public function test_guests_are_sent_to_login()
    {
        $this->get(route('settings.edit'))->assertRedirect(route('login'));
        $this->put(route('settings.update'), [self::KEY => 8])->assertRedirect(route('login'));
    }

    public function test_the_owner_and_admins_can_open_the_page()
    {
        foreach ([UserRole::Owner, UserRole::Admin] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())
                ->get(route('settings.edit'))
                ->assertOk();
        }
    }

    public function test_managers_and_users_get_a_403()
    {
        foreach ([User::factory()->manager()->create(), User::factory()->create()] as $actor) {
            $this->actingAs($actor)->get(route('settings.edit'))->assertForbidden();
            $this->actingAs($actor)->put(route('settings.update'), [self::KEY => 5])->assertForbidden();
        }

        $this->assertSame(9, Setting::highDailyHoursThreshold());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_page_shows_the_default_when_nothing_was_saved()
    {
        $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())
            ->get(route('settings.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/edit')
                ->where('settings.'.self::KEY, 9)
                ->where('lastChange', null));
    }

    public function test_saving_stores_the_value_and_applies_it_at_once()
    {
        $this->save(6)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('settings.edit'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->assertSame(6, Setting::highDailyHoursThreshold());
        $this->assertSame('6', Setting::where('key', self::KEY)->value('value'));
    }

    public function test_the_page_shows_who_changed_the_settings_last()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Ada Admin']);

        $this->save(7, actor: $admin);

        $this->actingAs($admin)->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('settings.'.self::KEY, 7)
            ->where('lastChange.by', 'Ada Admin')
            ->has('lastChange.at'));
    }

    public function test_a_change_is_written_to_the_audit_log_with_the_old_and_new_value()
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $this->save(10, actor: $admin);
        $this->save(12, actor: $admin);

        $logs = AuditLog::where('action', 'settings.changed')->orderBy('id')->get();

        $this->assertCount(2, $logs);
        $this->assertSame($admin->id, $logs[0]->actor_id);
        $this->assertSame([self::KEY => '9'], $logs[0]->before);
        $this->assertSame([self::KEY => '10'], $logs[0]->after);
        $this->assertSame([self::KEY => '10'], $logs[1]->before);
        $this->assertSame([self::KEY => '12'], $logs[1]->after);
        $this->assertSame('High daily hours warning: 10 → 12', $logs[1]->subject_summary);
    }

    public function test_saving_the_same_value_changes_nothing_and_is_not_logged()
    {
        $this->save(9)->assertSessionHasNoErrors();

        $this->assertSame(0, AuditLog::count());
        $this->assertSame(0, Setting::where('key', self::KEY)->count());
    }

    public function test_invalid_values_are_rejected_and_nothing_is_saved()
    {
        foreach (['', 0, 25, -3, 9.5, 'abc'] as $value) {
            $this->save($value)->assertSessionHasErrors(self::KEY);
        }

        $this->assertSame(9, Setting::highDailyHoursThreshold());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_limits_1_and_24_are_accepted()
    {
        $this->save(1)->assertSessionHasNoErrors();
        $this->assertSame(1, Setting::highDailyHoursThreshold());

        $this->save(24)->assertSessionHasNoErrors();
        $this->assertSame(24, Setting::highDailyHoursThreshold());
    }

    public function test_the_error_message_is_plain()
    {
        $this->save(30)->assertSessionHasErrors([self::KEY => 'Enter a whole number between 1 and 24.']);
    }
}
