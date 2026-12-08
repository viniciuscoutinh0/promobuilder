<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppEnvironment;
use App\Models\AppRoleAssignment;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppRoleAssignment>
 */
final class AppRoleAssignmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'environment' => AppEnvironment::Preview,
            'role' => 'aprovador',
            'email' => fake()->unique()->userName().'@promofarma.com.br',
            'group_id' => null,
        ];
    }
}
