<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\SaveDataset;
use App\Data\HouseData\DatasetData;
use App\Enums\SourceAccess;
use App\Exceptions\HouseData\InvalidDataset;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\ProjectDataSource;
use App\Models\SourceFolder;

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
        'access' => SourceAccess::Approval,
        'folder' => null,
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

it('stores the access the admin chose', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    $dataset = app(SaveDataset::class)->handle(null, datasetData($connection, ['access' => SourceAccess::Free]));

    expect($dataset->refresh())->is_restricted->toBeFalse()->is_global->toBeFalse();
});

it('keeps the source in the projects that had added it when the admin restricts it', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();
    $dataset = app(SaveDataset::class)->handle(null, datasetData($connection, ['access' => SourceAccess::Free]));
    $use = ProjectDataSource::factory()->for($dataset, 'grantable')->create();

    app(SaveDataset::class)->handle($dataset, datasetData($connection, ['access' => SourceAccess::Approval]));

    expect(Dataset::query()->usableBy($use->project)->pluck('id')->all())->toBe([$dataset->id]);
});

it('stores the folder it goes in', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    $source = app(SaveDataset::class)->handle(null, datasetData($connection, ['folder' => 'Vendas']));

    expect($source->refresh()->folder)->toBe('Vendas');
});

it('creates the folder row when the folder is new', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    app(SaveDataset::class)->handle(null, datasetData($connection, ['folder' => 'Vendas']));

    expect(SourceFolder::query()->sole()->name)->toBe('Vendas');
});

it('files the dataset under the existing spelling of its folder, and at the root when the folder is blank', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();
    SourceFolder::factory()->create(['name' => 'Vendas']);

    $filed = app(SaveDataset::class)->handle(null, datasetData($connection, ['folder' => ' vendas ']));
    $root = app(SaveDataset::class)->handle(null, datasetData($connection, ['name' => 'outro', 'folder' => '  ']));

    expect($filed->refresh()->folder)->toBe('Vendas')
        ->and($root->refresh()->folder)->toBeNull()
        ->and(SourceFolder::query()->count())->toBe(1);
});
