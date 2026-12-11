<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\OutgoingEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OutgoingEmailsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');
    }

    /**
     * @param  array<string, string>  $query
     * @return list<string>
     */
    private function subjects(array $query = []): array
    {
        $response = $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())
            ->get(route('outgoing-emails.index', $query))
            ->assertSessionHasNoErrors();

        return collect($response->viewData('page')['props']['emails'])->pluck('subject')->all();
    }

    public function test_admins_and_the_owner_can_list_emails_newest_first_with_a_status(): void
    {
        $old = OutgoingEmail::factory()->sent()->create(['subject' => 'Old', 'created_at' => '2026-11-01 08:00:00']);
        $new = OutgoingEmail::factory()->create(['subject' => 'New', 'to_email' => ['a@example.com', 'b@example.com'], 'created_at' => '2026-11-02 08:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'Retry', 'error_count' => 1, 'created_at' => '2026-10-30 08:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'Gave up', 'error_count' => 3, 'created_at' => '2026-10-29 08:00:00']);

        foreach ([UserRole::Admin, UserRole::Owner] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())
                ->get(route('outgoing-emails.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('outgoing-emails/index')
                    ->where('emails.0.subject', 'New')
                    ->where('emails.0.to', 'a@example.com, b@example.com')
                    ->where('emails.0.status', 'pending')
                    ->where('emails.1.status', 'sent')
                    ->where('emails.2.status', 'retrying')
                    ->where('emails.3.status', 'failed')
                    ->where('pagination.total', 4));
        }
    }

    public function test_the_list_starts_two_months_back_and_ends_today_by_default(): void
    {
        OutgoingEmail::factory()->create(['subject' => 'Too old', 'created_at' => '2026-09-09 23:59:00']);
        OutgoingEmail::factory()->create(['subject' => 'First day', 'created_at' => '2026-09-10 00:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'Today', 'created_at' => '2026-11-10 11:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'Tomorrow', 'created_at' => '2026-11-11 00:00:00']);

        $this->assertSame(['Today', 'First day'], $this->subjects());

        $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())->get(route('outgoing-emails.index'))
            ->assertInertia(fn (Assert $page) => $page->where('filters', ['to' => '', 'subject' => '', 'from' => '2026-09-10', 'until' => '2026-11-10']));
    }

    public function test_the_dates_are_inclusive_and_can_be_changed(): void
    {
        OutgoingEmail::factory()->create(['subject' => 'Early', 'created_at' => '2026-08-01 00:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'Late', 'created_at' => '2026-08-02 23:30:00']);
        OutgoingEmail::factory()->create(['subject' => 'After', 'created_at' => '2026-08-03 00:00:00']);

        $this->assertSame(['Late', 'Early'], $this->subjects(['from' => '2026-08-01', 'until' => '2026-08-02']));
    }

    public function test_the_to_and_subject_filters_find_the_text_anywhere_ignoring_case(): void
    {
        OutgoingEmail::factory()->create(['subject' => 'Weekly report', 'to_email' => ['ann@example.com'], 'created_at' => '2026-11-03 08:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'Overtime: Bob', 'to_email' => ['bob@example.com', 'jane@example.com'], 'created_at' => '2026-11-04 08:00:00']);

        $this->assertSame(['Weekly report'], $this->subjects(['to' => 'NN@exam']));
        $this->assertSame(['Overtime: Bob'], $this->subjects(['to' => 'jane']));
        $this->assertSame(['Overtime: Bob'], $this->subjects(['subject' => 'TIME']));
        $this->assertSame([], $this->subjects(['to' => 'ann', 'subject' => 'overtime']));
        $this->assertSame(['Overtime: Bob'], $this->subjects(['to' => 'bob', 'subject' => 'overtime']));
    }

    public function test_like_characters_in_the_search_are_matched_literally(): void
    {
        OutgoingEmail::factory()->create(['subject' => '100% done', 'created_at' => '2026-11-03 08:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'Not related', 'created_at' => '2026-11-04 08:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'a_b', 'created_at' => '2026-11-05 08:00:00']);
        OutgoingEmail::factory()->create(['subject' => 'axb', 'created_at' => '2026-11-06 08:00:00']);

        $this->assertSame(['100% done'], $this->subjects(['subject' => '%']));
        $this->assertSame(['a_b'], $this->subjects(['subject' => 'a_b']));
    }

    public function test_the_end_date_cannot_be_before_the_start_date(): void
    {
        $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())
            ->get(route('outgoing-emails.index', ['from' => '2026-11-05', 'until' => '2026-11-01']))
            ->assertSessionHasErrors('until');
    }

    public function test_the_list_is_paginated_at_50_by_default(): void
    {
        OutgoingEmail::factory()->count(55)->create();

        $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())
            ->get(route('outgoing-emails.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('emails', 50)
                ->where('pagination.total', 55)
                ->where('pagination.perPage', 50)
                ->where('pagination.perPageOptions', [25, 50, 100, 250])
                ->whereNot('pagination.nextUrl', null));
    }

    public function test_the_page_size_can_be_chosen_and_an_unknown_one_falls_back_to_50(): void
    {
        OutgoingEmail::factory()->count(105)->create();
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $this->actingAs($admin)
            ->get(route('outgoing-emails.index', ['perPage' => 25]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('emails', 25)
                ->where('pagination.perPage', 25)
                ->where('pagination.nextUrl', fn ($url) => str_contains($url, 'perPage=25')));

        $this->actingAs($admin)
            ->get(route('outgoing-emails.index', ['perPage' => 30]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('emails', 50)
                ->where('pagination.perPage', 50));
    }

    public function test_an_email_can_be_previewed_with_its_error_details(): void
    {
        $email = OutgoingEmail::factory()->create([
            'subject' => 'Weekly', 'html_body' => '<p>Hello Ann</p>', 'cc' => ['c@example.com'],
            'error_count' => 2, 'error_details' => 'RuntimeException: SMTP is down',
        ]);

        $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())
            ->get(route('outgoing-emails.show', $email))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outgoing-emails/show')
                ->where('email.html', '<p>Hello Ann</p>')
                ->where('email.cc', 'c@example.com')
                ->where('email.bcc', null)
                ->where('email.status', 'retrying')
                ->where('email.errorDetails', 'RuntimeException: SMTP is down'));
    }

    public function test_managers_and_users_cannot_see_the_emails(): void
    {
        $email = OutgoingEmail::factory()->create();
        $manager = User::factory()->manager()->create();

        foreach ([User::factory()->create(), $manager] as $person) {
            $this->actingAs($person)->get(route('outgoing-emails.index'))->assertForbidden();
            $this->actingAs($person)->get(route('outgoing-emails.show', $email))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('outgoing-emails.index'))->assertRedirect(route('login'));
    }
}
