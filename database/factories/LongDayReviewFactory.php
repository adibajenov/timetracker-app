<?php

namespace Database\Factories;

use App\Models\LongDayReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LongDayReview>
 */
class LongDayReviewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'date' => fake()->date(),
            'minutes' => 600,
            'reviewed_by' => null,
        ];
    }
}
