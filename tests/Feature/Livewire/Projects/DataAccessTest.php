<?php

declare(strict_types=1);

use App\Enums\ProjectSection;
use App\Enums\SourceAccess;
use App\Livewire\Projects\Chat;
use App\Livewire\Projects\DataAccess;
use App\Livewire\Projects\Header;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\ProjectMember;
use Livewire\Livewire;

it('groups the active sources by what the project can do with them', function (): void {
    $project = Project::factory()->create();
    $granted = Dataset::factory()->create(['label' => 'Produtos ativos']);
    DataGrant::factory()->approved()->for($project->owner)->for($granted, 'grantable')->create();
    NamedQuery::factory()->access(SourceAccess::Open)->create(['label' => 'Lojas abertas']);
    Dataset::factory()->access(SourceAccess::Free)->create(['label' => 'Feriados']);
    NamedQuery::factory()->create(['label' => 'Vendas por loja']);
    Dataset::factory()->create(['label' => 'Desligado', 'is_active' => false]);
    Dataset::factory()->for(DbConnection::factory()->inactive(), 'connection')->create(['label' => 'Conexão desligada']);

    Livewire::actingAs($project->owner)->test(DataAccess::class, ['project' => $project])
        ->assertSeeHtmlInOrder(['id="data-available"', 'Produtos ativos', 'Lojas abertas', 'id="data-free"', 'Feriados', 'Usar neste projeto', 'id="data-restricted"', 'Vendas por loja', 'Pedir acesso'])
        ->assertDontSee('Desligado')
        ->assertDontSee('Conexão desligada');
});

it('lets the owner add a free source and take it out', function (): void {
    $project = Project::factory()->create();
    $free = Dataset::factory()->access(SourceAccess::Free)->create(['label' => 'Feriados']);

    $page = Livewire::actingAs($project->owner)->test(DataAccess::class, ['project' => $project])
        ->call('add', 'dataset', $free->id)
        ->assertSeeHtmlInOrder(['id="data-available"', 'Feriados', 'Remover']);

    expect(Dataset::query()->usableBy($project)->count())->toBe(1);

    $page->call('remove', 'dataset', $free->id)->assertSee('Usar neste projeto');

    expect(Dataset::query()->usableBy($project)->count())->toBe(0);
});

it('does not let editors add a free source', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $free = Dataset::factory()->access(SourceAccess::Free)->create();

    Livewire::actingAs($editor)->test(DataAccess::class, ['project' => $project])
        ->assertDontSee('Usar neste projeto')
        ->call('add', 'dataset', $free->id)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === DataAccess::ONLY_OWNER);

    expect(Dataset::query()->usableBy($project)->count())->toBe(0);
});

it('lets the owner request access', function (): void {
    $project = Project::factory()->create();
    $dataset = Dataset::factory()->create();

    Livewire::actingAs($project->owner)->test(DataAccess::class, ['project' => $project])
        ->call('startRequest', 'dataset', $dataset->id)
        ->set('reason', 'Listar produtos no app')
        ->call('request')
        ->assertHasNoErrors()
        ->assertSee('Aguardando')
        ->assertDontSeeHtml("startRequest('dataset'");

    expect(DataGrant::query()->sole()->user_id)->toBe($project->owner_id);
});

it('requires a reason', function (): void {
    $project = Project::factory()->create();
    $dataset = Dataset::factory()->create();

    Livewire::actingAs($project->owner)->test(DataAccess::class, ['project' => $project])
        ->call('startRequest', 'dataset', $dataset->id)
        ->call('request')
        ->assertHasErrors(['reason']);
});

it('does not let editors request access', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $dataset = Dataset::factory()->create();

    Livewire::actingAs($editor)->test(DataAccess::class, ['project' => $project])
        ->call('startRequest', 'dataset', $dataset->id)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === DataAccess::ONLY_OWNER)
        ->set('reason', 'Listar produtos')
        ->call('request');

    expect(DataGrant::query()->count())->toBe(0);
});

it('is hidden from users who cannot view the project', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs(ProjectMember::factory()->create()->user)->test(DataAccess::class, ['project' => $project])->assertForbidden();
});

it('opens from the project menu and the chat menu as a section of Mais', function (): void {
    $project = Project::factory()->create();
    $open = 'project-section\', { section: \''.ProjectSection::CompanyData->value.'\' }';

    Livewire::actingAs($project->owner)->test(Header::class, ['project' => $project])->assertSeeHtml($open);
    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])->assertSeeHtml($open);
});
