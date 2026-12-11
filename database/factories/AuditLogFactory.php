<?php

namespace Database\Factories;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => null,
            'action' => 'time_entry.created',
            'subject_type' => null,
            'subject_id' => null,
            'subject_summary' => fake()->sentence(4),
            'before' => null,
            'after' => null,
        ];
    }
}
