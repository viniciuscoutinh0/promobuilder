<?php

declare(strict_types=1);

use App\Livewire\Projects\Header;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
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

it('deletes the project from the project menu and goes back to the list', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Header::class, ['project' => $project])
        ->assertSee('Excluir projeto')
        ->call('delete')
        ->assertRedirect(route('projects.index'));

    $this->assertSoftDeleted($project);
});

it('keeps editors, viewers and admins from deleting the project', function (Closure $person): void {
    $project = Project::factory()->create();

    Livewire::actingAs($person($project))->test(Header::class, ['project' => $project])
        ->assertDontSee('Excluir projeto')
        ->call('delete')
        ->assertNoRedirect();

    $this->assertNotSoftDeleted($project);
})->with([
    'editor' => [fn (Project $project) => ProjectMember::factory()->for($project)->create()->user],
    'viewer' => [fn (Project $project) => ProjectMember::factory()->viewer()->for($project)->create()->user],
    'admin' => [fn () => User::factory()->admin()->create()],
]);

it('keeps the project while the agent is answering', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['status' => 'running']);

    Livewire::actingAs($project->owner)->test(Header::class, ['project' => $project])
        ->call('delete')
        ->assertNoRedirect();

    $this->assertNotSoftDeleted($project);
});

it('refuses a page still open on a deleted project', function (): void {
    $project = Project::factory()->create(['name' => 'Trocas']);
    $page = Livewire::actingAs($project->owner)->test(Header::class, ['project' => $project]);
    Project::query()->find($project->id)->delete();

    $page->set('newName', 'Outro')->assertForbidden();
});
