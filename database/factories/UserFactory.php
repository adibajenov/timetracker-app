<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::User,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the user has the given role.
     */
    public function withRole(UserRole $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role,
        ]);
    }

    /**
     * Make the person a manager of a new project (or of the given one).
     */
    public function manager(?Project $project = null): static
    {
        return $this->afterCreating(function (User $user) use ($project) {
            ($project ?? Project::factory()->create())
                ->people()
                ->syncWithoutDetaching([$user->getKey() => ['is_manager' => true]]);
        });
    }
}
