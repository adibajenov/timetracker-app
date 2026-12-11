<?php

namespace Database\Factories;

use App\Models\OutgoingEmail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutgoingEmail>
 */
class OutgoingEmailFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject' => fake()->sentence(4),
            'user_id' => null,
            'to_email' => [fake()->safeEmail()],
            'cc' => null,
            'bcc' => null,
            'html_body' => '<p>'.fake()->sentence().'</p>',
            'sent' => false,
            'error_count' => 0,
            'error_details' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(['sent' => true]);
    }
}
