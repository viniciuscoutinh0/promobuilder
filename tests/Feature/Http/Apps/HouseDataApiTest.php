<?php

declare(strict_types=1);

use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\ProjectDataGrant;
use Illuminate\Support\Facades\Cache;

function grantedDataset(Project $project, array $attributes = []): Dataset
{
    $dataset = Dataset::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'name' => 'produtos',
        'source' => 'produtos',
        'columns' => [['name' => 'id', 'type' => 'integer'], ['name' => 'nome', 'type' => 'string'], ['name' => 'preco', 'type' => 'decimal']],
        ...$attributes,
    ]);
    ProjectDataGrant::factory()->approved()->for($project)->create(['grantable_type' => 'dataset', 'grantable_id' => $dataset->id]);

    return $dataset;
}

function grantedQuery(Project $project): NamedQuery
{
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'name' => 'vendas_por_loja',
        'sql' => 'select loja, sum(total) as total from vendas where loja = :loja and (:desde is null or dia >= :desde) group by loja',
        'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => true], ['name' => 'desde', 'type' => 'date', 'required' => false]],
    ]);
    ProjectDataGrant::factory()->approved()->for($project)->create(['grantable_type' => 'named_query', 'grantable_id' => $query->id]);

    return $query;
}

it('lists a granted dataset with filters', function (): void {
    $project = Project::factory()->create();
    grantedDataset($project);

    asApp($project)->getJson(apiUrl($project, '/datasets/produtos?'.http_build_query([
        'where' => json_encode(['preco' => ['gte' => 10]]),
        'orderBy' => 'preco',
        'order' => 'desc',
        'perPage' => 2,
    ])))
        ->assertOk()
        ->assertExactJson([
            'data' => [['id' => 3, 'nome' => 'Protetor', 'preco' => 59.9], ['id' => 2, 'nome' => 'Vitamina C', 'preco' => 25.5]],
            'page' => 1,
            'perPage' => 2,
            'hasMore' => true,
        ]);
});

it('refuses datasets without an approved grant', function (string $state): void {
    $project = Project::factory()->create();
    $dataset = Dataset::factory()->create(['name' => 'produtos']);
    if ($state !== 'none') {
        ProjectDataGrant::factory()->{$state}()->for($project)->create(['grantable_type' => 'dataset', 'grantable_id' => $dataset->id]);
    }

    asApp($project)->getJson(apiUrl($project, '/datasets/produtos'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'not_granted');
})->with(['none', 'rejected']);

it('refuses a grant of another project', function (): void {
    $project = Project::factory()->create();
    grantedDataset(Project::factory()->create());

    asApp($project)->getJson(apiUrl($project, '/datasets/produtos'))->assertForbidden();
});

it('refuses inactive datasets and connections', function (): void {
    $project = Project::factory()->create();
    $dataset = grantedDataset($project, ['is_active' => false]);

    asApp($project)->getJson(apiUrl($project, '/datasets/produtos'))->assertForbidden();

    $dataset->update(['is_active' => true]);
    $dataset->connection->update(['is_active' => false]);

    asApp($project)->getJson(apiUrl($project, '/datasets/produtos'))->assertForbidden();
});

it('validates dataset filters against the exposed columns', function (array $query): void {
    $project = Project::factory()->create();
    grantedDataset($project);

    asApp($project)->getJson(apiUrl($project, '/datasets/produtos?'.http_build_query($query)))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid');
})->with([
    'hidden column' => [['where' => json_encode(['custo' => 3])]],
    'unknown operator' => [['where' => json_encode(['preco' => ['regex' => 'x']])]],
    'order by hidden column' => [['orderBy' => 'custo']],
    'in with too many values' => [['where' => json_encode(['id' => ['in' => range(1, 501)]])]],
    'nested value' => [['where' => json_encode(['nome' => ['eq' => ['a']]])]],
]);

it('runs a granted named query with typed parameters', function (): void {
    $project = Project::factory()->create();
    grantedQuery($project);

    asApp($project)->postJson(apiUrl($project, '/queries/vendas_por_loja'), ['params' => ['loja' => '1', 'desde' => '2026-11-02']])
        ->assertOk()
        ->assertExactJson(['data' => [['loja' => 1, 'total' => 50]]]);

    asApp($project)->postJson(apiUrl($project, '/queries/vendas_por_loja'), ['params' => ['loja' => 1]])
        ->assertOk()
        ->assertExactJson(['data' => [['loja' => 1, 'total' => 150]]]);
});

it('validates named query parameters', function (array $params): void {
    $project = Project::factory()->create();
    grantedQuery($project);

    asApp($project)->postJson(apiUrl($project, '/queries/vendas_por_loja'), ['params' => $params])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid');
})->with([
    'missing required' => [[]],
    'wrong type' => [['loja' => 'abc']],
    'bad date' => [['loja' => 1, 'desde' => 'ontem']],
    'unknown parameter' => [['loja' => 1, 'extra' => 1]],
]);

it('answers 502 when the house database fails, without details', function (): void {
    $project = Project::factory()->create();
    $dataset = grantedDataset($project);
    $dataset->connection->update(['database' => '/nonexistent/house.sqlite']);

    asApp($project)->getJson(apiUrl($project, '/datasets/produtos'))
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'source_unavailable')
        ->assertDontSee('nonexistent');
});

it('answers 503 when the house database is at its query limit', function (): void {
    config()->set('promobuilder.house_data.max_concurrent_queries', 1);
    $project = Project::factory()->create();
    $dataset = grantedDataset($project);
    $held = Cache::lock("house:{$dataset->db_connection_id}:slot:0", 60);
    $held->get();

    asApp($project)->getJson(apiUrl($project, '/datasets/produtos'))
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'source_busy');

    $held->release();
});
