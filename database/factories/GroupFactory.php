<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Group;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Group>
 */
final class GroupFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'can_create_projects' => false,
        ];
    }

    public function creators(): static
    {
        return $this->state(fn (array $attributes): array => [
            'can_create_projects' => true,
        ]);
    }
}
