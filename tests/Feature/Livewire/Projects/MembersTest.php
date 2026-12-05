<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Livewire\Projects\Members;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Livewire\Livewire;

it('lets the owner share the project with a person picked from everyone else', function (): void {
    $project = Project::factory()->create();
    $person = User::factory()->create(['name' => 'Ana Souza']);

    Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('open')
        ->assertSee('Ana Souza')
        ->set('userId', $person->id)
        ->set('role', ProjectRole::Viewer->value)
        ->call('share')
        ->assertHasNoErrors()
        ->assertSee('Visualizador');

    expect($person->can('view', $project))->toBeTrue()
        ->and($person->can('update', $project))->toBeFalse();
});

it('asks for a person and refuses the owner', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('share')
        ->assertHasErrors(['userId' => 'required'])
        ->set('userId', $project->owner_id)
        ->call('share')
        ->assertHasErrors(['userId' => 'not_in']);
});

it('lets the owner change a role and remove a person', function (): void {
    $project = Project::factory()->create();
    $member = ProjectMember::factory()->for($project)->create();

    $component = Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('changeRole', $member->id, ProjectRole::Viewer->value);

    expect($member->user->can('update', $project))->toBeFalse();

    $component->call('remove', $member->id);

    expect($member->user->can('view', $project))->toBeFalse();
});

it('shows members who has the project but keeps the choice with the owner', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $other = ProjectMember::factory()->viewer()->for($project)->create();
    $outsider = User::factory()->create();

    Livewire::actingAs($editor)->test(Members::class, ['project' => $project])
        ->call('open')
        ->assertSee([$project->owner->name, $other->user->name])
        ->assertDontSee($outsider->name)
        ->set('userId', $outsider->id)
        ->call('share')
        ->call('remove', $other->id);

    expect($outsider->can('view', $project))->toBeFalse()
        ->and($other->user->can('view', $project))->toBeTrue();
});
