<?php

declare(strict_types=1);

use App\Models\AgentSkill;
use App\Models\Project;
use App\Queries\Skills\ProjectSkillsQuery;

it('lists the skills turned on in the project that are still active in the catalog, by name', function (): void {
    $project = Project::factory()->create();
    $project->agentSkills()->attach([
        AgentSkill::factory()->create(['name' => 'tom-de-voz'])->id,
        AgentSkill::factory()->create(['name' => 'laws-of-ux'])->id,
        AgentSkill::factory()->inactive()->create(['name' => 'antiga'])->id,
    ]);
    AgentSkill::factory()->create(['name' => 'outro-projeto']);

    expect(app(ProjectSkillsQuery::class)->handle($project)->pluck('name')->all())->toBe(['laws-of-ux', 'tom-de-voz']);
});
