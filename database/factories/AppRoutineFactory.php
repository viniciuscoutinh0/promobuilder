<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AppRoutine;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppRoutine>
 */
final class AppRoutineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => 'estoque-baixo',
            'next_run_at' => now()->addDay(),
        ];
    }

    public function due(): static
    {
        return $this->state(fn (array $attributes): array => ['next_run_at' => now()->subMinute()]);
    }
}
