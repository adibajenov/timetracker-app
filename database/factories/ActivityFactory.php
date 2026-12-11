<?php

namespace Database\Factories;

use App\Enums\Billability;
use App\Models\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'default_billability' => Billability::Configurable,
            'is_active' => true,
            'is_system' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function withBillability(Billability $billability): static
    {
        return $this->state(['default_billability' => $billability]);
    }
}
