<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppAccess;
use App\Enums\ProjectKind;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Project>
 */
final class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'public_id' => Str::lower((string) Str::ulid()),
            'owner_id' => User::factory(),
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'knowledge' => null,
            'current_version_id' => null,
            'published_version_id' => null,
            'kind' => ProjectKind::App,
            'app_access' => AppAccess::Restricted,
            'app_db_max_mb' => null,
        ];
    }

    /**
     * A presentation (ADR 0014).
     */
    public function deck(): static
    {
        return $this->state(['kind' => ProjectKind::Deck]);
    }
}
