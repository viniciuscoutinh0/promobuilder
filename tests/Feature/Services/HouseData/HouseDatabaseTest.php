<?php

declare(strict_types=1);

use App\Data\HouseData\DatasetFilterData;
use App\Enums\ColumnType;
use App\Exceptions\HouseData\HouseDatabaseBusy;
use App\Exceptions\HouseData\HouseDatabaseUnavailable;
use App\Exceptions\HouseData\InvalidDataset;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Services\HouseData\HouseDatabase;
use Illuminate\Support\Facades\Cache;

function produtosDataset(?DbConnection $connection = null): Dataset
{
    return Dataset::factory()->for($connection ?? DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'source' => 'produtos',
        'columns' => [
            ['name' => 'id', 'type' => 'integer'],
            ['name' => 'nome', 'type' => 'string'],
            ['name' => 'preco', 'type' => 'decimal'],
            ['name' => 'ativo', 'type' => 'boolean'],
        ],
    ]);
}

it('lists the tables and views of the database', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    expect(app(HouseDatabase::class)->sources($connection))->toBe(['produtos', 'produtos_ativos', 'vendas']);
});

it('describes the columns of a table', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    expect(app(HouseDatabase::class)->columns($connection, 'produtos'))->toBe([
        'id' => ColumnType::Integer,
        'nome' => ColumnType::String,
        'preco' => ColumnType::Decimal,
        'ativo' => ColumnType::Integer,
        'custo' => ColumnType::Decimal,
    ]);
});

it('reports an unreachable database without leaking the credentials', function (): void {
    $connection = DbConnection::factory()->sqlite('/nonexistent/dir/house.sqlite')->create();

    expect(fn () => app(HouseDatabase::class)->test($connection))->toThrow(HouseDatabaseUnavailable::class);

    try {
        app(HouseDatabase::class)->test($connection);
    } catch (HouseDatabaseUnavailable $exception) {
        expect($exception->getMessage())->not->toContain('/nonexistent');
    }
});

it('reads only the exposed columns of a dataset', function (): void {
    $page = app(HouseDatabase::class)->selectDataset(produtosDataset(), new DatasetFilterData(orderBy: 'id'));

    expect($page['rows'][0])->toBe(['id' => 1, 'nome' => 'Dipirona', 'preco' => 9.9, 'ativo' => true])
        ->and($page['rows'])->toHaveCount(4)
        ->and($page['hasMore'])->toBeFalse();
});

it('filters, orders and paginates a dataset', function (): void {
    $dataset = produtosDataset();
    $database = app(HouseDatabase::class);

    $filtered = $database->selectDataset($dataset, new DatasetFilterData(where: ['ativo' => true, 'preco' => ['gte' => 10]], orderBy: 'preco', direction: 'desc'));
    $contains = $database->selectDataset($dataset, new DatasetFilterData(where: ['nome' => ['contains' => 'dor']]));
    $in = $database->selectDataset($dataset, new DatasetFilterData(where: ['id' => ['in' => [1, 3]]], orderBy: 'id'));
    $paged = $database->selectDataset($dataset, new DatasetFilterData(orderBy: 'id', page: 2, perPage: 3));

    expect(array_column($filtered['rows'], 'nome'))->toBe(['Vitamina C', 'Dorflex'])
        ->and(array_column($contains['rows'], 'nome'))->toBe(['Dorflex'])
        ->and(array_column($in['rows'], 'id'))->toBe([1, 3])
        ->and(array_column($paged['rows'], 'id'))->toBe([4])
        ->and($paged['hasMore'])->toBeFalse()
        ->and($database->selectDataset($dataset, new DatasetFilterData(orderBy: 'id', perPage: 3))['hasMore'])->toBeTrue();
});

it('runs a named query with typed parameters', function (): void {
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'sql' => 'select loja, sum(total) as total from vendas where loja = :loja and dia >= :inicio group by loja',
        'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => true], ['name' => 'inicio', 'type' => 'date', 'required' => true]],
    ]);

    $rows = app(HouseDatabase::class)->runQuery($query, ['loja' => 1, 'inicio' => '2026-11-02']);

    expect($rows)->toBe([['loja' => 1, 'total' => 50]]);
});

it('never lets a named query change data', function (): void {
    $path = houseSqlite();
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite($path)->create(), 'connection')->create([
        'sql' => 'delete from vendas where loja = :loja',
        'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => true]],
    ]);

    rescue(fn () => app(HouseDatabase::class)->runQuery($query, ['loja' => 1]), report: false);

    expect((new PDO('sqlite:'.$path))->query('select count(*) from vendas')->fetchColumn())->toBe(3);
});

it('caps the rows a named query returns', function (): void {
    config()->set('promobuilder.house_data.max_query_rows', 2);
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'sql' => 'select id from produtos order by id',
        'parameters' => [],
    ]);

    expect(app(HouseDatabase::class)->runQuery($query, []))->toBe([['id' => 1], ['id' => 2]]);
});

it('converts the values of a described query to its column types, as datasets do', function (): void {
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'sql' => 'select id, cast(preco as text) as preco, ativo from produtos where id = 1',
        'parameters' => [],
        'columns' => [['name' => 'id', 'type' => 'integer'], ['name' => 'preco', 'type' => 'decimal'], ['name' => 'ativo', 'type' => 'boolean']],
    ]);

    expect(app(HouseDatabase::class)->runQuery($query, []))->toBe([['id' => 1, 'preco' => 9.9, 'ativo' => true]]);
});

it('describes the columns a named query returns, without its rows', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();
    $sql = 'select p.id, p.nome, p.preco as valor from produtos p where p.ativo = :ativo and p.id > :minimo';
    $parameters = [['name' => 'ativo', 'type' => 'boolean', 'required' => true], ['name' => 'minimo', 'type' => 'integer', 'required' => false]];

    expect(app(HouseDatabase::class)->describeQuery($connection, $sql, $parameters))->toBe([
        ['name' => 'id', 'type' => 'integer'],
        ['name' => 'nome', 'type' => 'string'],
        ['name' => 'valor', 'type' => 'decimal'],
    ]);
});

it('never filters or orders by a column the dataset does not expose', function (array $filter): void {
    expect(fn () => app(HouseDatabase::class)->selectDataset(produtosDataset(), new DatasetFilterData(...$filter)))
        ->toThrow(InvalidDataset::class);
})->with([
    'filter' => [['where' => ['custo' => 3]]],
    'order' => [['orderBy' => 'custo']],
]);

it('caps the page size', function (): void {
    config()->set('promobuilder.house_data.max_page_size', 2);

    $page = app(HouseDatabase::class)->selectDataset(produtosDataset(), new DatasetFilterData(orderBy: 'id', perPage: 1000));

    expect($page['rows'])->toHaveCount(2)->and($page['hasMore'])->toBeTrue();
});

it('binds a repeated placeholder positionally', function (): void {
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'sql' => 'select count(*) as n from vendas where (:loja is null or loja = :loja)',
        'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => false]],
    ]);

    expect(app(HouseDatabase::class)->runQuery($query, ['loja' => 1]))->toBe([['n' => 2]])
        ->and(app(HouseDatabase::class)->runQuery($query, ['loja' => null]))->toBe([['n' => 3]]);
});

it('refuses queries on an inactive connection', function (): void {
    $dataset = produtosDataset(DbConnection::factory()->sqlite(houseSqlite())->inactive()->create());

    expect(fn () => app(HouseDatabase::class)->selectDataset($dataset, new DatasetFilterData))->toThrow(HouseDatabaseUnavailable::class);
});

it('limits concurrent queries per database', function (): void {
    config()->set('promobuilder.house_data.max_concurrent_queries', 1);
    $dataset = produtosDataset();
    $held = Cache::lock("house:{$dataset->db_connection_id}:slot:0", 60);
    $held->get();

    expect(fn () => app(HouseDatabase::class)->selectDataset($dataset, new DatasetFilterData))->toThrow(HouseDatabaseBusy::class);

    $held->release();
});

it('leaves binary columns out of the exposable columns', function (): void {
    $path = houseSqlite();
    (new PDO('sqlite:'.$path))->exec('create table arquivos (id integer primary key, conteudo blob)');

    expect(array_keys(app(HouseDatabase::class)->columns(DbConnection::factory()->sqlite($path)->create(), 'arquivos')))->toBe(['id']);
});
