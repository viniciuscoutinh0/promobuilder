<?php

declare(strict_types=1);

use App\Actions\Skills\ActivateProjectSkill;
use App\Actions\Skills\DeactivateProjectSkill;
use App\Exceptions\Skills\ProjectSkillLimitReached;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Models\AgentSkill;
use App\Models\Group;
use App\Models\Project;

it('turns a skill on in a project, recording who did it, and off again', function (): void {
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create();

    app(ActivateProjectSkill::class)->handle($project, $skill, $project->owner);
    app(ActivateProjectSkill::class)->handle($project, $skill, $project->owner);

    expect($project->agentSkills()->pluck('agent_skills.id')->all())->toBe([$skill->id])
        ->and($project->agentSkills()->sole()->pivot->activated_by)->toBe($project->owner->id);

    app(DeactivateProjectSkill::class)->handle($project, $skill);

    expect($project->agentSkills()->count())->toBe(0);
});

it('refuses a skill the person cannot see', function (): void {
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create();
    $skill->groups()->attach(Group::factory()->create());

    expect(fn () => app(ActivateProjectSkill::class)->handle($project, $skill, $project->owner))->toThrow(SkillNotAvailable::class);
    expect($project->agentSkills()->count())->toBe(0);
});

it('refuses an inactive skill', function (): void {
    $project = Project::factory()->create();

    expect(fn () => app(ActivateProjectSkill::class)->handle($project, AgentSkill::factory()->inactive()->create(), $project->owner))
        ->toThrow(SkillNotAvailable::class);
});

it('refuses a skill over the limit of a project', function (): void {
    $project = Project::factory()->create();
    $project->agentSkills()->attach(AgentSkill::factory()->count(ActivateProjectSkill::LIMIT)->create());

    expect(fn () => app(ActivateProjectSkill::class)->handle($project, AgentSkill::factory()->create(), $project->owner))
        ->toThrow(ProjectSkillLimitReached::class);
});

it('does not count a skill turned off in the catalog toward the limit', function (): void {
    $project = Project::factory()->create();
    $project->agentSkills()->attach(AgentSkill::factory()->count(ActivateProjectSkill::LIMIT - 1)->create());
    $project->agentSkills()->attach(AgentSkill::factory()->inactive()->create());

    app(ActivateProjectSkill::class)->handle($project, AgentSkill::factory()->create(), $project->owner);

    expect($project->agentSkills()->count())->toBe(ActivateProjectSkill::LIMIT + 1);
});
