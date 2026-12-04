<?php

declare(strict_types=1);

use App\Actions\Skills\DeactivateProjectSkill;
use App\Models\AgentSkill;
use App\Models\Project;

it('turns a skill off in a project and leaves the others on', function (): void {
    $project = Project::factory()->create();
    [$skill, $other] = AgentSkill::factory()->count(2)->create()->all();
    $project->agentSkills()->attach([$skill->id, $other->id]);

    app(DeactivateProjectSkill::class)->handle($project, $skill);

    expect($project->agentSkills()->pluck('agent_skills.id')->all())->toBe([$other->id]);
});
