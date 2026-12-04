<?php

declare(strict_types=1);

use App\Livewire\Projects\Header;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Version;
use Livewire\Livewire;

it('does not let viewers restore versions', function (): void {
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    $version = Version::factory()->for($project)->create();

    Livewire::actingAs($viewer)->test(Header::class, ['project' => $project])
        ->call('restore', $version->id);

    expect($project->versions()->count())->toBe(1);
});

it('marks the current version in the versions menu', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['summary' => 'Página inicial']);
    $project->update(['current_version_id' => $version->id]);

    Livewire::actingAs($project->owner)->test(Header::class, ['project' => $project])
        ->assertSeeInOrder(['Página inicial', 'Atual']);
});

it('renames the project from the project menu', function (): void {
    $project = Project::factory()->create(['name' => 'Controle de trocas de produtos']);

    Livewire::actingAs($project->owner)->test(Header::class, ['project' => $project])
        ->assertSee('Renomear')
        ->set('newName', 'Trocas nas lojas')
        ->call('rename')
        ->assertHasNoErrors();

    expect($project->refresh()->name)->toBe('Trocas nas lojas');
});

it('asks for a name and keeps viewers from renaming', function (): void {
    $project = Project::factory()->create(['name' => 'Trocas']);

    Livewire::actingAs($project->owner)->test(Header::class, ['project' => $project])
        ->set('newName', ' ')
        ->call('rename')
        ->assertHasErrors(['newName' => 'required']);

    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    Livewire::actingAs($viewer)->test(Header::class, ['project' => $project])
        ->assertDontSee('Renomear')
        ->set('newName', 'Outro')
        ->call('rename');

    expect($project->refresh()->name)->toBe('Trocas');
});
