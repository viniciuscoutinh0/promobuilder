<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\SaveNamedQuery;
use App\Data\HouseData\NamedQueryData;
use App\Enums\SourceAccess;
use App\Exceptions\HouseData\InvalidNamedQuery;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Models\ProjectDataSource;

function namedQueryData(DbConnection $connection, array $overrides = []): NamedQueryData
{
    return new NamedQueryData(...[
        'connectionId' => $connection->id,
        'name' => 'vendas_por_loja',
        'label' => 'Vendas por loja',
        'description' => null,
        'sql' => 'select loja, sum(total) as total from vendas where loja = :loja group by loja',
        'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => true]],
        'isActive' => true,
        'access' => SourceAccess::Approval,
        'folder' => null,
        ...$overrides,
    ]);
}

it('stores a read query with its parameters', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    $query = app(SaveNamedQuery::class)->handle(null, namedQueryData($connection));

    expect($query->refresh())
        ->name->toBe('vendas_por_loja')
        ->parameters->toBe([['name' => 'loja', 'type' => 'integer', 'required' => true]]);
});

it('stores the columns the query returns, for the agent', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();
    $data = namedQueryData($connection, ['sql' => 'select id, nome from produtos where id = :loja']);

    expect(app(SaveNamedQuery::class)->handle(null, $data)->refresh()->columns)
        ->toBe([['name' => 'id', 'type' => 'integer'], ['name' => 'nome', 'type' => 'string']]);
});

it('still saves the query when its columns cannot be described', function (): void {
    $connection = DbConnection::factory()->sqlite('/nao/existe.sqlite')->create();

    expect(app(SaveNamedQuery::class)->handle(null, namedQueryData($connection))->refresh()->columns)->toBeNull();
});

it('accepts common table expressions and comments', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();
    $sql = "-- total por loja\nwith t as (select loja, total from vendas)\nselect loja, sum(total) as total from t where loja = :loja group by loja";

    expect(app(SaveNamedQuery::class)->handle(null, namedQueryData($connection, ['sql' => $sql]))->sql)->toBe($sql);
});

it('refuses SQL that is not a single read', function (string $sql): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    expect(fn () => app(SaveNamedQuery::class)->handle(null, namedQueryData($connection, ['sql' => $sql, 'parameters' => []])))
        ->toThrow(InvalidNamedQuery::class);
})->with([
    'delete' => ['delete from vendas'],
    'two statements' => ['select 1; delete from vendas'],
    'exec' => ['exec sp_who'],
    'select into' => ['select * into copia from vendas'],
    'update in cte' => ['with x as (select 1 as a) update vendas set total = 0'],
]);

it('requires the parameters to match the placeholders', function (string $sql, array $parameters): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    expect(fn () => app(SaveNamedQuery::class)->handle(null, namedQueryData($connection, ['sql' => $sql, 'parameters' => $parameters])))
        ->toThrow(InvalidNamedQuery::class);
})->with([
    'undeclared placeholder' => ['select * from vendas where loja = :loja', []],
    'unused parameter' => ['select * from vendas', [['name' => 'loja', 'type' => 'integer', 'required' => true]]],
]);

it('is not fooled by comment markers or quotes inside literals and identifiers', function (string $sql): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    expect(fn () => app(SaveNamedQuery::class)->handle(null, namedQueryData($connection, ['sql' => $sql, 'parameters' => []])))
        ->toThrow(InvalidNamedQuery::class);
})->with([
    'dash dash in string' => ["select 1 as '--'; exec xp_cmdshell 'x'"],
    'quote in identifier' => ["select \"a'b\" from vendas; delete from vendas --'"],
    'unterminated string' => ["select 'abc from vendas"],
]);

it('keeps placeholders apart from literals and comments', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();
    $sql = "select ':fake' as a, [b:c] as d from vendas where loja = :loja -- :comentario";

    expect(app(SaveNamedQuery::class)->handle(null, namedQueryData($connection, ['sql' => $sql]))->sql)->toBe($sql);
});

it('keeps the query in the projects that had added it when the admin restricts it', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();
    $query = app(SaveNamedQuery::class)->handle(null, namedQueryData($connection, ['access' => SourceAccess::Free]));
    $use = ProjectDataSource::factory()->for($query, 'grantable')->create();

    app(SaveNamedQuery::class)->handle($query, namedQueryData($connection, ['access' => SourceAccess::Approval]));

    expect(NamedQuery::query()->usableBy($use->project)->pluck('id')->all())->toBe([$query->id]);
});

it('stores the folder it goes in', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    $source = app(SaveNamedQuery::class)->handle(null, namedQueryData($connection, ['folder' => 'Vendas']));

    expect($source->refresh()->folder)->toBe('Vendas');
});
