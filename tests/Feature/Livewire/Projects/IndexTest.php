<?php

declare(strict_types=1);

use App\Livewire\Projects\Index;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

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

it('shows on each card whether the app is published and when it changed', function (): void {
    $user = User::factory()->create(['name' => 'Ana Souza']);
    $project = Project::factory()->for($user, 'owner')->create(['name' => 'Trocas']);
    $version = Version::factory()->for($project)->create();
    $project->update(['published_version_id' => $version->id]);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('Publicado')
        ->assertSee('Editado');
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

it('shows on each card whether the project is an app or a presentation', function (): void {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create(['name' => 'Painel']);
    Project::factory()->for($user, 'owner')->deck()->create(['name' => 'Resultado do mês']);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSeeHtml('data-project-kind="app"')
        ->assertSeeHtml('data-project-kind="deck"')
        ->assertSee('Apresentação');
});

it('shows who works on each project: the owner first, three people at most and the rest behind +N', function (): void {
    $owner = User::factory()->create(['name' => 'Ana Souza']);
    $project = Project::factory()->for($owner, 'owner')->create(['name' => 'Trocas']);
    foreach (['Bruno Lima', 'Carla Dias', 'Davi Melo', 'Eva Rocha'] as $name) {
        ProjectMember::factory()->for($project)->for(User::factory()->create(['name' => $name]))->create();
    }

    $html = Livewire::actingAs($owner)->test(Index::class)
        ->assertSeeInOrder(['Ana Souza', 'Bruno Lima', 'Carla Dias', '+2'])
        ->assertSee('Davi Melo, Eva Rocha') // the +2's tooltip
        ->html();

    expect(substr_count($html, 'data-slot="avatar"'))->toBe(4);
});

it('offers a presentation made from an app to the people who edit it', function (): void {
    $user = User::factory()->creator()->create();
    $mine = Project::factory()->for($user, 'owner')->create();
    $edited = Project::factory()->create();
    ProjectMember::factory()->for($edited)->for($user)->create();
    $viewed = Project::factory()->create();
    ProjectMember::factory()->viewer()->for($viewed)->for($user)->create();
    $deck = Project::factory()->deck()->for($user, 'owner')->create();

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('Criar apresentação a partir deste app')
        ->assertSeeHtml(e(route('projects.create', ['from' => $mine->public_id])))
        ->assertSeeHtml(e(route('projects.create', ['from' => $edited->public_id])))
        ->assertDontSeeHtml(e(route('projects.create', ['from' => $viewed->public_id])))
        ->assertDontSeeHtml(e(route('projects.create', ['from' => $deck->public_id])));
});

it('offers no presentation to a person who does not create projects', function (): void {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create();

    Livewire::actingAs($user)->test(Index::class)->assertDontSee('Criar apresentação a partir deste app');
});

it('decides the presentation menu of every card without a query per card', function (): void {
    $user = User::factory()->creator()->create();
    $queries = function () use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($user)->test(Index::class);

        return count(DB::getQueryLog());
    };
    ProjectMember::factory()->for(Project::factory())->for($user)->create();
    $one = $queries();

    ProjectMember::factory()->count(4)->for($user)->create();

    expect($queries())->toBe($one);
});

it('deletes a project from its card and tells the sidebar', function (): void {
    $user = User::factory()->create();
    $project = Project::factory()->for($user, 'owner')->create(['name' => 'Trocas']);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('Excluir projeto')
        ->call('delete', $project->id)
        ->assertDontSee('Trocas')
        ->assertDispatched('project::changed');

    $this->assertSoftDeleted($project);
});

it('keeps people from deleting a project shared with them, or one they do not see', function (): void {
    $user = User::factory()->create();
    $shared = Project::factory()->create();
    ProjectMember::factory()->for($shared)->for($user)->create();
    $other = Project::factory()->create();

    $page = Livewire::actingAs($user)->test(Index::class)->assertDontSee('Excluir projeto')->call('delete', $shared->id);
    $page->call('delete', $other->id)->assertOk()->assertNotDispatched('project::changed');

    $this->assertNotSoftDeleted($shared);
    $this->assertNotSoftDeleted($other);
});
