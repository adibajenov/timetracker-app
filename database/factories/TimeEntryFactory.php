<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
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
            'project_id' => Project::factory(),
            'activity_id' => Activity::factory(),
            'date' => now()->toDateString(),
            'duration_minutes' => 60,
            'notes' => null,
            'billable' => true,
        ];
    }

    public function onDate(string $date): static
    {
        return $this->state(['date' => $date]);
    }

    public function lasting(int $hours, int $minutes = 0): static
    {
        return $this->state(['duration_minutes' => $hours * 60 + $minutes]);
    }
}
