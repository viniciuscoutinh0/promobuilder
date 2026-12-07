<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\ProjectInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectInvitation>
 */
final class ProjectInvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'email' => mb_strtolower(fake()->unique()->userName()).'@promofarma.com.br',
            'role' => ProjectRole::Editor,
            'invited_by' => null,
        ];
    }

    public function viewer(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => ProjectRole::Viewer,
        ]);
    }
}
