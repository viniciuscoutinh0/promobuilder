<?php

declare(strict_types=1);

use App\Enums\ProjectSection;
use App\Enums\SourceAccess;
use App\Livewire\Projects\Chat;
use App\Livewire\Projects\DataAccess;
use App\Livewire\Projects\DataRequest;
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
        ->assertSeeHtmlInOrder(['id="data-available"', 'Produtos ativos', 'Lojas abertas', 'id="data-free"', 'Feriados', 'Usar Feriados neste projeto', 'id="data-restricted"', 'Vendas por loja', 'Pedir acesso'])
        ->assertDontSee('Desligado')
        ->assertDontSee('Conexão desligada');
});

it('lets the owner add a free source and take it out', function (): void {
    $project = Project::factory()->create();
    $free = Dataset::factory()->access(SourceAccess::Free)->create(['label' => 'Feriados']);

    $page = Livewire::actingAs($project->owner)->test(DataAccess::class, ['project' => $project])
        ->call('addDataSource', 'dataset', $free->id)
        ->assertSeeHtmlInOrder(['id="data-available"', 'Feriados', 'Remover']);

    expect(Dataset::query()->usableBy($project)->count())->toBe(1);

    $page->call('removeDataSource', 'dataset', $free->id)->assertSeeHtml('Usar Feriados neste projeto');

    expect(Dataset::query()->usableBy($project)->count())->toBe(0);
});

it('does not let editors add a free source', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $free = Dataset::factory()->access(SourceAccess::Free)->create();

    Livewire::actingAs($editor)->test(DataAccess::class, ['project' => $project])
        ->assertDontSeeHtml("addDataSource('dataset', {$free->id})")
        ->call('addDataSource', 'dataset', $free->id)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === DataAccess::ONLY_OWNER);

    expect(Dataset::query()->usableBy($project)->count())->toBe(0);
});

it('shows a request the owner sent from anywhere', function (): void {
    $project = Project::factory()->create();
    $dataset = Dataset::factory()->create();

    $page = Livewire::actingAs($project->owner)->test(DataAccess::class, ['project' => $project])
        ->assertSeeHtml("request-data-access', { type: 'dataset', id: {$dataset->id} }");

    DataGrant::factory()->for($project->owner)->for($dataset, 'grantable')->create();

    $page->dispatch(DataRequest::CHANGED)->assertSee('Aguardando');
});

it('does not offer editors to ask for access', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    Dataset::factory()->create();

    Livewire::actingAs($editor)->test(DataAccess::class, ['project' => $project])
        ->assertSee(DataAccess::ONLY_OWNER)
        ->assertDontSeeHtml('request-data-access');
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
