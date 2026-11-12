<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\SaveDataset;
use App\Data\HouseData\DatasetData;
use App\Exceptions\HouseData\InvalidDataset;
use App\Models\DbConnection;

function datasetData(DbConnection $connection, array $overrides = []): DatasetData
{
    return new DatasetData(...[
        'connectionId' => $connection->id,
        'name' => 'produtos',
        'label' => 'Produtos',
        'description' => 'Catálogo',
        'source' => 'produtos',
        'columns' => ['id', 'nome', 'preco'],
        'isActive' => true,
        ...$overrides,
    ]);
}

it('stores the chosen columns with the types read from the database', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    $dataset = app(SaveDataset::class)->handle(null, datasetData($connection));

    expect($dataset->refresh()->columns)->toBe([
        ['name' => 'id', 'type' => 'integer'],
        ['name' => 'nome', 'type' => 'string'],
        ['name' => 'preco', 'type' => 'decimal'],
    ]);
});

it('refuses columns the source does not have', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    expect(fn () => app(SaveDataset::class)->handle(null, datasetData($connection, ['columns' => ['id', 'senha']])))
        ->toThrow(InvalidDataset::class, 'senha');
});

it('refuses a source the database does not have', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    expect(fn () => app(SaveDataset::class)->handle(null, datasetData($connection, ['source' => 'clientes'])))
        ->toThrow(InvalidDataset::class, 'clientes');
});
