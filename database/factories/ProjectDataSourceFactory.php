<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GrantableKind;
use App\Enums\SourceAccess;
use App\Models\Dataset;
use App\Models\Project;
use App\Models\ProjectDataSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectDataSource>
 */
final class ProjectDataSourceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'grantable_type' => GrantableKind::Dataset->value,
            'grantable_id' => Dataset::factory()->access(SourceAccess::Free),
        ];
    }
}
