<?php

namespace Tests\Feature;

use App\Models\OutgoingEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutgoingEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_and_multiple_addresses(): void
    {
        $user = User::factory()->create();

        $email = OutgoingEmail::create([
            'subject' => 'Weekly report',
            'user_id' => $user->getKey(),
            'to_email' => ['a@example.com', 'b@example.com'],
            'cc' => ['c@example.com'],
            'html_body' => '<p>Hi</p>',
        ])->fresh();

        $this->assertFalse($email->sent);
        $this->assertSame(0, $email->error_count);
        $this->assertNull($email->bcc);
        $this->assertNull($email->error_details);
        $this->assertSame(['a@example.com', 'b@example.com'], $email->to_email);
        $this->assertSame(['c@example.com'], $email->cc);
        $this->assertTrue($email->recipient->is($user));
    }

    public function test_the_email_is_kept_when_the_person_is_permanently_deleted(): void
    {
        $user = User::factory()->create();
        $email = OutgoingEmail::factory()->create(['user_id' => $user->getKey()]);

        $user->forceDelete();

        $this->assertNull($email->fresh()->user_id);
    }
}
