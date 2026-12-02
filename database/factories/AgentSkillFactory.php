<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AgentSkill;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AgentSkill>
 */
final class AgentSkillFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::slug(fake()->unique()->words(2, true));

        return [
            'name' => $name,
            'title' => Str::headline($name),
            'description' => fake()->sentence(),
            'body' => "# Instruções\n\n".fake()->paragraph(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
