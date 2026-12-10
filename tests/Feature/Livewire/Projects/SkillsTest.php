<?php

declare(strict_types=1);

use App\Actions\Skills\ActivateProjectSkill;
use App\Livewire\Projects\Skills;
use App\Models\AgentSkill;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use Livewire\Livewire;

it('stops showing the skills when the user loses access', function (): void {
    $member = ProjectMember::factory()->viewer()->create();
    $component = Livewire::actingAs($member->user)->test(Skills::class, ['project' => $member->project]);
    $member->delete();

    $component->call('$refresh')->assertForbidden();
});

it('lists the catalog and platform skills and lets an editor turn one on and off', function (): void {
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create(['title' => 'Laws of UX']);

    $component = Livewire::actingAs($project->owner)->test(Skills::class, ['project' => $project])
        ->assertSee('Laws of UX')
        ->assertSee('design-system')
        ->call('toggle', $skill->id)
        ->assertHasNoErrors();

    expect($project->agentSkills()->pluck('agent_skills.id')->all())->toBe([$skill->id]);

    $component->call('toggle', $skill->id);

    expect($project->agentSkills()->count())->toBe(0);
});

it('shows a skill turned on by someone else even when the viewer cannot pick it, and lets them turn it off only', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $skill = AgentSkill::factory()->create(['title' => 'Tom do Marketing']);
    $skill->groups()->attach(Group::factory()->create());
    $project->agentSkills()->attach($skill);

    $component = Livewire::actingAs($editor)->test(Skills::class, ['project' => $project])
        ->assertSee('Tom do Marketing')
        ->call('toggle', $skill->id);

    expect($project->agentSkills()->count())->toBe(0);

    $component->call('toggle', $skill->id);

    expect($project->agentSkills()->count())->toBe(0);
});

it('tells the editor when the project is at the limit', function (): void {
    $project = Project::factory()->create();
    $project->agentSkills()->attach(AgentSkill::factory()->count(ActivateProjectSkill::LIMIT)->create());
    $extra = AgentSkill::factory()->create();

    Livewire::actingAs($project->owner)->test(Skills::class, ['project' => $project])
        ->assertSee('Desative uma antes.')
        ->call('toggle', $extra->id);

    expect($project->agentSkills()->count())->toBe(ActivateProjectSkill::LIMIT);
});

it('lets a viewer see the skills but not turn them on', function (): void {
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    $skill = AgentSkill::factory()->create(['title' => 'Laws of UX']);

    Livewire::actingAs($viewer)->test(Skills::class, ['project' => $project])
        ->assertSee('Laws of UX')
        ->call('toggle', $skill->id);

    expect($project->agentSkills()->count())->toBe(0);
});

it('lists to a presentation only the platform skills of presentations', function (): void {
    $project = Project::factory()->deck()->create();

    Livewire::actingAs($project->owner)->test(Skills::class, ['project' => $project])
        ->assertSee('deck-layouts')
        ->assertSee('design-system')
        ->assertDontSee('crud-page');
});
