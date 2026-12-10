<?php

declare(strict_types=1);

use App\Models\AgentSkill;
use App\Models\Project;
use App\Models\User;
use App\Queries\Skills\SkillPickerQuery;

it('lists the catalog skills the person may tag, marking those on in the project, and the platform skills', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Ana']);
    $on = AgentSkill::factory()->create(['title' => 'Laws of UX', 'created_by' => $admin->id]);
    $off = AgentSkill::factory()->create(['title' => 'Tom de voz']);
    $project = Project::factory()->create();
    $project->agentSkills()->attach($on);

    $picker = app(SkillPickerQuery::class)->handle($project->owner, $project->kind, $project);

    expect($picker['catalog'])->toBe([
        ['id' => $on->id, 'title' => 'Laws of UX', 'description' => $on->description, 'author' => 'Ana', 'active' => true],
        ['id' => $off->id, 'title' => 'Tom de voz', 'description' => $off->description, 'author' => null, 'active' => false],
    ])
        ->and(array_column($picker['platform'], 'name'))->toContain('design-system')
        ->and(array_column(app(SkillPickerQuery::class)->handle($project->owner, $project->kind)['catalog'], 'active'))->toBe([false, false]);
});

it('lists only the platform skills of the kind of project', function (): void {
    $project = Project::factory()->deck()->create();

    $platform = array_column(app(SkillPickerQuery::class)->handle($project->owner, $project->kind, $project)['platform'], 'name');

    expect($platform)->toContain('deck-layouts')->not->toContain('forms');
});
