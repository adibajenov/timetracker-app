<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'is_active' => true,
            'is_system' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function subProjectOf(Project $parent): static
    {
        return $this->state(['parent_id' => $parent->getKey()]);
    }

    /**
     * Assign the given people, managers first when `$managers` is given.
     *
     * @param  iterable<User>  $people
     * @param  iterable<User>  $managers
     */
    public function withPeople(iterable $people = [], iterable $managers = []): static
    {
        return $this->afterCreating(function (Project $project) use ($people, $managers) {
            foreach ($people as $person) {
                $project->people()->syncWithoutDetaching([$person->getKey() => ['is_manager' => false]]);
            }

            foreach ($managers as $manager) {
                $project->people()->syncWithoutDetaching([$manager->getKey() => ['is_manager' => true]]);
            }
        });
    }
}
