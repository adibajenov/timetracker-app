<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-20 12:00:00');

        $this->admin = User::factory()->withRole(UserRole::Admin)->create(['name' => 'Ada Admin']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function log(array $attributes = []): AuditLog
    {
        return AuditLog::factory()->create([
            'action' => AuditAction::TimeEntryCreated->value,
            'created_at' => '2026-10-16 09:12:00',
            ...$attributes,
        ]);
    }

    private function index(array $query = [], ?User $actor = null)
    {
        return $this->actingAs($actor ?? $this->admin)->get(route('audit-log.index', $query));
    }

    // Access

    public function test_guests_are_sent_to_login()
    {
        $log = $this->log();

        $this->get(route('audit-log.index'))->assertRedirect(route('login'));
        $this->get(route('audit-log.show', $log))->assertRedirect(route('login'));
    }

    public function test_the_owner_and_admins_can_read_the_log()
    {
        $log = $this->log();

        foreach ([UserRole::Owner, UserRole::Admin] as $role) {
            $actor = User::factory()->withRole($role)->create();

            $this->index(actor: $actor)->assertOk();
            $this->actingAs($actor)->get(route('audit-log.show', $log))->assertOk();
        }
    }

    public function test_managers_and_users_get_a_403()
    {
        $log = $this->log();

        foreach ([User::factory()->manager()->create(), User::factory()->create()] as $actor) {
            $this->index(actor: $actor)->assertForbidden();
            $this->actingAs($actor)->get(route('audit-log.show', $log))->assertForbidden();
        }
    }

    // The list

    public function test_rows_are_newest_first_with_plain_wording()
    {
        $older = $this->log(['created_at' => '2026-10-02 14:20:00', 'action' => 'settings.changed', 'subject_summary' => 'High daily hours warning: 9 → 10', 'actor_id' => $this->admin->id]);
        $newer = $this->log(['created_at' => '2026-10-16 09:12:00', 'action' => 'time_entry.updated', 'subject_summary' => 'John Smith, 3 Sep 2026, Acme Website, Development']);

        $this->index()->assertInertia(fn (Assert $page) => $page
            ->component('audit-log/index')
            ->has('entries', 2)
            ->where('entries.0.id', $newer->id)
            ->where('entries.0.when', '16 Oct 2026, 09:12')
            ->where('entries.0.who', '–')
            ->where('entries.0.action', 'Time entry edited')
            ->where('entries.0.subject', 'John Smith, 3 Sep 2026, Acme Website, Development')
            ->where('entries.1.id', $older->id)
            ->where('entries.1.who', 'Ada Admin')
            ->where('entries.1.action', 'Settings changed'));
    }

    public function test_entries_made_at_the_same_moment_keep_a_stable_order_newest_first()
    {
        $first = $this->log();
        $second = $this->log();

        $this->index()->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.id', $second->id)
            ->where('entries.1.id', $first->id));
    }

    public function test_an_unknown_action_falls_back_to_its_raw_name()
    {
        $this->log(['action' => 'something.new']);

        $this->index()->assertInertia(fn (Assert $page) => $page->where('entries.0.action', 'something.new'));
    }

    public function test_an_empty_log_says_so_in_the_pagination()
    {
        $this->index()->assertInertia(fn (Assert $page) => $page
            ->has('entries', 0)
            ->where('pagination.total', 0)
            ->where('pagination.from', 0)
            ->where('pagination.to', 0));
    }

    public function test_the_list_is_paged_at_50_rows_by_default()
    {
        AuditLog::factory()->count(120)->create(['created_at' => '2026-10-16 09:12:00']);

        $this->index()->assertInertia(fn (Assert $page) => $page
            ->has('entries', 50)
            ->where('pagination.from', 1)
            ->where('pagination.to', 50)
            ->where('pagination.total', 120)
            ->where('pagination.perPage', 50)
            ->where('pagination.perPageOptions', [25, 50, 100, 250])
            ->where('pagination.previousUrl', null)
            ->where('pagination.nextUrl', fn ($url) => str_contains($url, 'page=2')));

        $this->index(['page' => 3])->assertInertia(fn (Assert $page) => $page
            ->has('entries', 20)
            ->where('pagination.from', 101)
            ->where('pagination.to', 120)
            ->where('pagination.nextUrl', null)
            ->whereNot('pagination.previousUrl', null));
    }

    public function test_the_page_size_can_be_chosen_and_is_kept_in_the_page_links()
    {
        AuditLog::factory()->count(60)->create(['created_at' => '2026-10-16 09:12:00']);

        $this->index(['perPage' => 25])->assertInertia(fn (Assert $page) => $page
            ->has('entries', 25)
            ->where('pagination.perPage', 25)
            ->where('pagination.nextUrl', fn ($url) => str_contains($url, 'perPage=25')));
    }

    public function test_an_unknown_page_size_falls_back_to_50()
    {
        AuditLog::factory()->count(120)->create(['created_at' => '2026-10-16 09:12:00']);

        foreach (['30', '0', '-5', 'abc', '1000'] as $perPage) {
            $this->index(['perPage' => $perPage])->assertInertia(fn (Assert $page) => $page
                ->has('entries', 50)
                ->where('pagination.perPage', 50));
        }
    }

    // Filters

    public function test_filter_by_date_range_including_both_days()
    {
        $this->log(['created_at' => '2026-10-01 00:00:00', 'subject_summary' => 'first']);
        $this->log(['created_at' => '2026-10-15 23:59:59', 'subject_summary' => 'last']);
        $this->log(['created_at' => '2026-09-30 23:59:59', 'subject_summary' => 'before']);
        $this->log(['created_at' => '2026-10-16 00:00:00', 'subject_summary' => 'after']);

        $this->index(['from' => '2026-10-01', 'to' => '2026-10-15'])->assertInertia(fn (Assert $page) => $page
            ->has('entries', 2)
            ->where('entries.0.subject', 'last')
            ->where('entries.1.subject', 'first'));

        $this->index(['from' => '2026-10-16'])->assertInertia(fn (Assert $page) => $page->has('entries', 1));
        $this->index(['to' => '2026-09-30'])->assertInertia(fn (Assert $page) => $page->has('entries', 1));
    }

    public function test_filtering_by_person_finds_what_they_did_and_what_was_done_to_them()
    {
        $maria = User::factory()->create(['name' => 'Maria Garcia']);
        $other = User::factory()->create();

        $byMaria = $this->log(['actor_id' => $maria->id, 'subject_summary' => 'by Maria']);
        $toMaria = $this->log(['actor_id' => $this->admin->id, 'person_id' => $maria->id, 'subject_summary' => 'to Maria']);
        $this->log(['actor_id' => $this->admin->id, 'person_id' => $other->id, 'subject_summary' => 'to someone else']);
        $this->log(['actor_id' => $other->id, 'subject_summary' => 'by someone else']);

        $this->index(['who' => $maria->id])->assertInertia(fn (Assert $page) => $page
            ->has('entries', 2)
            ->where('entries.0.id', $toMaria->id)
            ->where('entries.1.id', $byMaria->id));
    }

    public function test_filter_by_action()
    {
        $this->log(['action' => 'time_entry.deleted']);
        $this->log(['action' => 'settings.changed']);

        $this->index(['action' => 'time_entry.deleted'])->assertInertia(fn (Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0.action', 'Time entry deleted'));
    }

    public function test_search_the_subject()
    {
        $this->log(['subject_summary' => 'John Smith, 3 Sep 2026, Acme Website, Development']);
        $this->log(['subject_summary' => 'Maria Garcia, 7 Sep 2026, Internal, Legal Holiday']);

        $this->index(['q' => 'acme'])->assertInertia(fn (Assert $page) => $page->has('entries', 1));
        $this->index(['q' => 'garcia'])->assertInertia(fn (Assert $page) => $page->has('entries', 1));
        $this->index(['q' => 'nothing like this'])->assertInertia(fn (Assert $page) => $page->has('entries', 0));
    }

    public function test_search_treats_percent_and_underscore_literally()
    {
        $this->log(['subject_summary' => '100% done']);
        $this->log(['subject_summary' => 'plain text']);

        $this->index(['q' => '%'])->assertInertia(fn (Assert $page) => $page->has('entries', 1));
        $this->index(['q' => '_'])->assertInertia(fn (Assert $page) => $page->has('entries', 0));
    }

    public function test_filters_combine()
    {
        $maria = User::factory()->create();

        $this->log(['actor_id' => $maria->id, 'action' => 'time_entry.created', 'subject_summary' => 'Acme', 'created_at' => '2026-10-10 10:00:00']);
        $this->log(['actor_id' => $maria->id, 'action' => 'time_entry.deleted', 'subject_summary' => 'Acme', 'created_at' => '2026-10-10 10:00:00']);
        $this->log(['actor_id' => $maria->id, 'action' => 'time_entry.created', 'subject_summary' => 'Globex', 'created_at' => '2026-10-10 10:00:00']);
        $this->log(['actor_id' => $maria->id, 'action' => 'time_entry.created', 'subject_summary' => 'Acme', 'created_at' => '2026-09-01 10:00:00']);

        $this->index([
            'who' => $maria->id,
            'action' => 'time_entry.created',
            'q' => 'Acme',
            'from' => '2026-10-01',
            'to' => '2026-10-31',
        ])->assertInertia(fn (Assert $page) => $page->has('entries', 1));
    }

    public function test_the_chosen_filters_are_sent_back_and_the_options_are_listed()
    {
        $this->index(['q' => 'Acme', 'action' => 'settings.changed'])->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', 'Acme')
            ->where('filters.action', 'settings.changed')
            ->where('filters.from', '')
            ->has('people', 1)
            ->where('people.0.name', 'Ada Admin')
            ->has('actions', count(AuditAction::cases()))
            ->where('actions.0', ['value' => 'time_entry.created', 'label' => 'Time entry added']));
    }

    public function test_invalid_filter_values_are_ignored()
    {
        $this->log();

        $this->index(['from' => 'not a date', 'action' => 'made.up', 'who' => 'abc'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('entries', 1)
                ->where('filters.from', '')
                ->where('filters.action', '')
                ->where('filters.who', ''));
    }

    // One entry

    public function test_an_edit_shows_before_and_after_with_the_changed_values_marked()
    {
        $log = $this->log([
            'action' => 'time_entry.updated',
            'actor_id' => $this->admin->id,
            'subject_summary' => 'John Smith, 2026-09-03, Acme Website, Development',
            'before' => ['date' => '2026-09-03', 'project' => 'Acme Website', 'minutes' => 480, 'billable' => true, 'notes' => null],
            'after' => ['date' => '2026-09-03', 'project' => 'Acme Website', 'minutes' => 630, 'billable' => true, 'notes' => 'Release night'],
        ]);

        $this->actingAs($this->admin)->get(route('audit-log.show', $log))->assertInertia(fn (Assert $page) => $page
            ->component('audit-log/show')
            ->where('entry.action', 'Time entry edited')
            ->where('entry.when', '16 Oct 2026, 09:12')
            ->where('entry.who', 'Ada Admin (Admin)')
            ->where('entry.subject', 'John Smith, 2026-09-03, Acme Website, Development')
            ->where('entry.hasBefore', true)
            ->where('entry.hasAfter', true)
            ->where('entry.rows', [
                ['label' => 'Date', 'before' => '3 Sep 2026', 'after' => '3 Sep 2026', 'changed' => false],
                ['label' => 'Project', 'before' => 'Acme Website', 'after' => 'Acme Website', 'changed' => false],
                ['label' => 'Time', 'before' => '8h 00m', 'after' => '10h 30m', 'changed' => true],
                ['label' => 'Billing', 'before' => 'Billable', 'after' => 'Billable', 'changed' => false],
                ['label' => 'Notes', 'before' => '–', 'after' => 'Release night', 'changed' => true],
            ]));
    }

    public function test_a_created_item_has_only_the_after_side()
    {
        $log = $this->log(['before' => null, 'after' => ['minutes' => 90]]);

        $this->actingAs($this->admin)->get(route('audit-log.show', $log))->assertInertia(fn (Assert $page) => $page
            ->where('entry.hasBefore', false)
            ->where('entry.hasAfter', true)
            ->where('entry.rows', [['label' => 'Time', 'before' => null, 'after' => '1h 30m', 'changed' => false]]));
    }

    public function test_a_deleted_item_has_only_the_before_side()
    {
        $log = $this->log(['action' => 'time_entry.deleted', 'before' => ['minutes' => 45], 'after' => null]);

        $this->actingAs($this->admin)->get(route('audit-log.show', $log))->assertInertia(fn (Assert $page) => $page
            ->where('entry.hasBefore', true)
            ->where('entry.hasAfter', false)
            ->where('entry.rows', [['label' => 'Time', 'before' => '0h 45m', 'after' => null, 'changed' => false]]));
    }

    public function test_a_settings_change_uses_the_plain_setting_name()
    {
        $log = $this->log([
            'action' => 'settings.changed',
            'before' => ['high_daily_hours_threshold' => '9'],
            'after' => ['high_daily_hours_threshold' => '10'],
        ]);

        $this->actingAs($this->admin)->get(route('audit-log.show', $log))->assertInertia(fn (Assert $page) => $page
            ->where('entry.rows', [['label' => 'High daily hours warning', 'before' => '9', 'after' => '10', 'changed' => true]]));
    }

    public function test_an_entry_without_values_or_a_known_person_still_renders()
    {
        $log = $this->log(['actor_id' => null, 'subject_summary' => null, 'before' => null, 'after' => null]);

        $this->actingAs($this->admin)->get(route('audit-log.show', $log))->assertInertia(fn (Assert $page) => $page
            ->where('entry.who', '–')
            ->where('entry.subject', '–')
            ->where('entry.rows', []));
    }

    public function test_an_unknown_entry_is_a_404()
    {
        $this->actingAs($this->admin)->get(route('audit-log.show', 999))->assertNotFound();
    }

    // Read-only

    public function test_entries_cannot_be_changed_or_deleted()
    {
        $log = $this->log();

        try {
            $log->update(['subject_summary' => 'tampered']);
            $this->fail('An audit log entry was changed.');
        } catch (LogicException) {
            // expected
        }

        try {
            $log->delete();
            $this->fail('An audit log entry was deleted.');
        } catch (LogicException) {
            // expected
        }

        $this->assertNotSame('tampered', $log->fresh()->subject_summary);
        $this->assertSame(1, AuditLog::count());
    }

    public function test_there_is_no_way_to_edit_or_delete_entries_over_http()
    {
        $log = $this->log();

        $this->actingAs($this->admin)->put(route('audit-log.show', $log))->assertStatus(405);
        $this->actingAs($this->admin)->patch(route('audit-log.show', $log))->assertStatus(405);
        $this->actingAs($this->admin)->delete(route('audit-log.show', $log))->assertStatus(405);
        $this->actingAs($this->admin)->post(route('audit-log.index'))->assertStatus(405);
    }

    // Recording

    public function test_the_logger_records_who_did_what_to_whom()
    {
        $maria = User::factory()->create();

        $entry = app(AuditLogger::class)->record(
            $this->admin,
            AuditAction::PersonAdded,
            $maria,
            'Maria Garcia',
            null,
            ['name' => 'Maria Garcia'],
            $maria,
        );

        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertSame($maria->id, $entry->person_id);
        $this->assertSame('person.added', $entry->action);
        $this->assertSame($maria->id, $entry->subject_id);
        $this->assertSame('Person added', $entry->actionLabel());
    }

    public function test_every_action_has_its_own_plain_label()
    {
        $labels = array_map(fn (AuditAction $action) => $action->label(), AuditAction::cases());

        $this->assertSame($labels, array_values(array_unique($labels)));
        $this->assertNotContains('', $labels);
        $this->assertContains('Month approved (self-approved)', $labels);
    }

    public function test_a_deleted_person_keeps_their_entries_and_name_and_a_removed_one_loses_the_name()
    {
        $maria = User::factory()->create(['name' => 'Maria']);
        $this->log(['actor_id' => $maria->id, 'person_id' => $maria->id]);

        $maria->delete();

        $this->index()->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.who', 'Maria'));

        $maria->forceDelete();

        $this->index()->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.who', '–'));
    }
}
