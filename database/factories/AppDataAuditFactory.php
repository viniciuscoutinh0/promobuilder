<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\AppDataAudit;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppDataAudit>
 */
final class AppDataAuditFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'user_id' => null,
            'environment' => AppEnvironment::Production,
            'action' => AppDataAuditAction::Update,
            'table_name' => 'tasks',
            'row_id' => 1,
            'before' => null,
            'after' => null,
        ];
    }
}
