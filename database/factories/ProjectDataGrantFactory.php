<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GrantableKind;
use App\Enums\GrantStatus;
use App\Models\Dataset;
use App\Models\Project;
use App\Models\ProjectDataGrant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectDataGrant>
 */
final class ProjectDataGrantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'grantable_type' => GrantableKind::Dataset->value,
            'grantable_id' => Dataset::factory(),
            'status' => GrantStatus::Pending,
            'reason' => 'Mostrar o catálogo no app.',
            'requested_by' => null,
            'decided_by' => null,
            'decided_at' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => GrantStatus::Approved, 'decided_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => GrantStatus::Rejected, 'decided_at' => now()]);
    }
}
