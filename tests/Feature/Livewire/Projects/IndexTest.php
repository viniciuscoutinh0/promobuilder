<?php

declare(strict_types=1);

use App\Livewire\Projects\Index;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use Livewire\Livewire;

it('lists the user\'s projects only', function (): void {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create(['name' => 'Meu Painel']);
    Project::factory()->create(['name' => 'Projeto Alheio']);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('Meu Painel')
        ->assertDontSee('Projeto Alheio');
});

it('links to the new project screen for people who create projects', function (): void {
    Livewire::actingAs(User::factory()->creator()->create())->test(Index::class)
        ->assertSeeHtml(route('projects.create'));

    Livewire::actingAs(User::factory()->create())->test(Index::class)
        ->assertDontSeeHtml(route('projects.create'));
});

it('searches the projects by name', function (): void {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create(['name' => 'Painel de Vendas']);
    Project::factory()->for($user, 'owner')->create(['name' => 'Checklist de Loja']);

    Livewire::actingAs($user)->test(Index::class)
        ->set('filters.search', 'painel')
        ->assertSee('Painel de Vendas')
        ->assertDontSee('Checklist de Loja');
});

it('filters the projects the person owns from the ones shared with them', function (): void {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create(['name' => 'Meu Painel']);
    $shared = Project::factory()->create(['name' => 'Painel Compartilhado']);
    ProjectMember::factory()->for($shared)->for($user)->create();

    Livewire::actingAs($user)->test(Index::class)
        ->set('filters.scope', 'mine')
        ->assertSee('Meu Painel')
        ->assertDontSee('Painel Compartilhado')
        ->set('filters.scope', 'shared')
        ->assertSee('Painel Compartilhado')
        ->assertDontSee('Meu Painel');
});

it('shows on each card whether the app is published, who owns it and when it changed', function (): void {
    $user = User::factory()->create(['name' => 'Ana Souza']);
    $project = Project::factory()->for($user, 'owner')->create(['name' => 'Trocas']);
    $version = Version::factory()->for($project)->create();
    $project->update(['published_version_id' => $version->id]);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('Publicado')
        ->assertSee('Editado')
        ->assertSeeHtml('data-project-thumbnail');
});

it('clears the search and scope from the empty result', function (): void {
    $user = User::factory()->creator()->create();

    Livewire::actingAs($user)->test(Index::class)
        ->set('filters.search', 'nada')
        ->set('filters.scope', 'mine')
        ->assertSee('Mostrar todos')
        ->call('clearFilters')
        ->assertSet('filters', ['search' => '', 'scope' => 'all']);
});
