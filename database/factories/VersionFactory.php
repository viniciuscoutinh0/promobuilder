<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Models\Project;
use App\Models\Version;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Version>
 */
final class VersionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'number' => fake()->unique()->numberBetween(1, 100000),
            'commit_sha' => fake()->sha1(),
            'source' => VersionSource::Chat,
            'summary' => fake()->sentence(),
            'message_id' => null,
            'created_by' => null,
            'build_status' => BuildStatus::Succeeded,
            'build_log' => null,
            'built_at' => now(),
            'autofix_attempt' => 0,
            'app_config' => null,
            'app_migrations' => null,
        ];
    }

    public function pendingBuild(): static
    {
        return $this->state(fn (array $attributes): array => [
            'build_status' => BuildStatus::Pending,
            'built_at' => null,
        ]);
    }

    public function failedBuild(): static
    {
        return $this->state(fn (array $attributes): array => [
            'build_status' => BuildStatus::Failed,
            'build_log' => 'error TS2304: Cannot find name',
            'build_failure' => BuildFailure::TypeCheck,
            'built_at' => now(),
        ]);
    }
}
