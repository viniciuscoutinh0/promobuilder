<?php

declare(strict_types=1);

use App\Enums\GrantStatus;
use App\Livewire\Projects\DataAccess;
use App\Livewire\Projects\Show;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\ProjectDataGrant;
use App\Models\ProjectMember;
use Livewire\Livewire;

it('lists the active sources with the project status', function (): void {
    $project = Project::factory()->create();
    $granted = Dataset::factory()->create(['label' => 'Produtos ativos']);
    NamedQuery::factory()->create(['label' => 'Vendas por loja']);
    Dataset::factory()->create(['label' => 'Desligado', 'is_active' => false]);
    Dataset::factory()->for(DbConnection::factory()->inactive(), 'connection')->create(['label' => 'Conexão desligada']);
    ProjectDataGrant::factory()->approved()->for($project)->create(['grantable_type' => 'dataset', 'grantable_id' => $granted->id]);

    Livewire::actingAs($project->owner)->test(DataAccess::class, ['project' => $project])
        ->assertSee('Produtos ativos')
        ->assertSee('Aprovado')
        ->assertSee('Vendas por loja')
        ->assertDontSee('Desligado')
        ->assertDontSee('Conexão desligada');
});

it('lets the owner request access', function (): void {
    $project = Project::factory()->create();
    $dataset = Dataset::factory()->create();

    Livewire::actingAs($project->owner)->test(DataAccess::class, ['project' => $project])
        ->call('startRequest', 'dataset', $dataset->id)
        ->set('reason', 'Listar produtos no app')
        ->call('request')
        ->assertHasNoErrors()
        ->assertSee('Aguardando');

    expect(ProjectDataGrant::query()->sole())
        ->status->toBe(GrantStatus::Pending)
        ->reason->toBe('Listar produtos no app');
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
        ->assertForbidden();

    Livewire::actingAs($editor)->test(DataAccess::class, ['project' => $project])
        ->set('reason', 'Listar produtos')
        ->call('request')
        ->assertForbidden();

    expect(ProjectDataGrant::query()->count())->toBe(0);
});

it('is hidden from users who cannot view the project', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs(ProjectMember::factory()->create()->user)->test(DataAccess::class, ['project' => $project])->assertForbidden();
});

it('renders inside the project page', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])->assertSeeLivewire(DataAccess::class);
});
