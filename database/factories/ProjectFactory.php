<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppAccess;
use App\Enums\ProjectRole;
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
            'app_access' => AppAccess::Restricted,
            'app_db_max_mb' => null,
        ];
    }

    /**
     * Adds the owner as a member, as CreateProject does.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Project $project): void {
            $project->members()->create([
                'user_id' => $project->owner_id,
                'role' => ProjectRole::Owner,
            ]);
        });
    }
}
