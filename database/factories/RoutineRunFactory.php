<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppEnvironment;
use App\Enums\RoutineRunStatus;
use App\Enums\RoutineTrigger;
use App\Models\Project;
use App\Models\RoutineRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoutineRun>
 */
final class RoutineRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => 'estoque-baixo',
            'environment' => AppEnvironment::Production,
            'trigger' => RoutineTrigger::Schedule,
            'status' => RoutineRunStatus::Succeeded,
            'rows' => 0,
        ];
    }

    public function failed(string $error = 'Não deu.'): static
    {
        return $this->state(fn (array $attributes): array => ['status' => RoutineRunStatus::Failed, 'error' => $error]);
    }
}
