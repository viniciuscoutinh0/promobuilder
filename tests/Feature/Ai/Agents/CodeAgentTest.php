<?php

declare(strict_types=1);

use App\Ai\Agents\CodeAgent;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\ProjectDataGrant;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->workspacesPath);
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

it('tells the agent which company data the project may use', function (): void {
    $project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($project);

    $dataset = Dataset::factory()->create([
        'name' => 'produtos_ativos',
        'description' => 'Produtos à venda',
        'columns' => [['name' => 'id', 'type' => 'integer'], ['name' => 'nome', 'type' => 'string']],
    ]);
    $query = NamedQuery::factory()->create([
        'name' => 'vendas_por_loja',
        'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => true], ['name' => 'inicio', 'type' => 'date', 'required' => false]],
    ]);
    $hidden = Dataset::factory()->create(['name' => 'salarios']);
    $pending = Dataset::factory()->create(['name' => 'clientes']);

    ProjectDataGrant::factory()->approved()->for($project)->create(['grantable_type' => 'dataset', 'grantable_id' => $dataset->id]);
    ProjectDataGrant::factory()->approved()->for($project)->create(['grantable_type' => 'named_query', 'grantable_id' => $query->id]);
    ProjectDataGrant::factory()->for($project)->create(['grantable_type' => 'dataset', 'grantable_id' => $pending->id]);
    ProjectDataGrant::factory()->approved()->create(['grantable_type' => 'dataset', 'grantable_id' => $hidden->id]);

    $instructions = (new CodeAgent($project, app(ProjectWorkspace::class)))->instructions();

    expect($instructions)
        ->toContain('produtos_ativos')
        ->toContain('Produtos à venda')
        ->toContain('id: number')
        ->toContain('nome: string')
        ->toContain('vendas_por_loja')
        ->toContain('loja: number')
        ->toContain('inicio?: string')
        ->not->toContain('salarios')
        ->not->toContain('clientes');
});

it('says when no company data is approved', function (): void {
    $project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($project);

    expect((new CodeAgent($project, app(ProjectWorkspace::class)))->instructions())
        ->toContain('No company data is approved for this project yet');
});
