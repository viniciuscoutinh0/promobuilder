<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppEnvironment;
use App\Models\AppRecord;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppRecord>
 */
final class AppRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'environment' => AppEnvironment::Preview,
            'collection' => 'tasks',
            'owner_id' => fn (array $attributes): int => Project::query()->whereKey($attributes['project_id'])->value('owner_id') ?? User::factory()->create()->id,
            'data' => ['title' => fake()->sentence(3)],
        ];
    }
}
