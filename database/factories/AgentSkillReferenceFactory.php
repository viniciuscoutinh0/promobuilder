<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AgentSkill;
use App\Models\AgentSkillReference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentSkillReference>
 */
final class AgentSkillReferenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'agent_skill_id' => AgentSkill::factory(),
            'path' => 'references/'.fake()->unique()->word().'.md',
            'content' => fake()->paragraph(),
        ];
    }
}
