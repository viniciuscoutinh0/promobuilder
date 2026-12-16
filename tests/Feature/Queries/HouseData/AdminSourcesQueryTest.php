<?php

declare(strict_types=1);

use App\Data\HouseData\SourceFilterData;
use App\Enums\SourceAccess;
use App\Enums\SourceStatus;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Queries\HouseData\AdminSourcesQuery;

/**
 * @param  class-string<Dataset|NamedQuery>  $model
 * @param  array<string, mixed>  $filters  SourceFilterData's named arguments
 * @return list<string>
 */
function adminSources(string $model, array $filters = []): array
{
    return app(AdminSourcesQuery::class)->handle($model, new SourceFilterData(...$filters))->pluck('name')->all();
}

it('lists every source by label when nothing narrows it', function (): void {
    Dataset::factory()->create(['name' => 'b', 'label' => 'Vendas']);
    Dataset::factory()->create(['name' => 'a', 'label' => 'Clientes', 'folder' => 'CRM']);

    expect(adminSources(Dataset::class))->toBe(['a', 'b']);
});

it('searches the label, the SDK name, the description and the folder, ignoring case', function (): void {
    NamedQuery::factory()->create(['name' => 'by_folder', 'label' => 'Zeta', 'description' => null, 'folder' => 'Lojas']);
    NamedQuery::factory()->create(['name' => 'by_label', 'label' => 'Vendas por LOJA', 'description' => null]);
    NamedQuery::factory()->create(['name' => 'loja_total', 'label' => 'Total', 'description' => null]);
    NamedQuery::factory()->create(['name' => 'by_text', 'label' => 'Outra', 'description' => 'Soma por loja']);
    NamedQuery::factory()->create(['name' => 'other', 'label' => 'Clientes', 'description' => 'Cadastro']);

    expect(adminSources(NamedQuery::class, ['search' => ' Loja ']))->toBe(['by_text', 'loja_total', 'by_label', 'by_folder']);
});

it('takes % and _ in the search as plain text', function (): void {
    Dataset::factory()->create(['name' => 'percent', 'label' => 'Margem 10%']);
    Dataset::factory()->create(['name' => 'plain', 'label' => 'Margem 100']);

    expect(adminSources(Dataset::class, ['search' => '10%']))->toBe(['percent'])
        ->and(adminSources(Dataset::class, ['search' => '_']))->toBe([]);
});

it('keeps one folder, or the root when the folder is empty', function (): void {
    Dataset::factory()->create(['name' => 'root', 'folder' => null]);
    Dataset::factory()->create(['name' => 'crm', 'folder' => 'CRM']);
    Dataset::factory()->create(['name' => 'sales', 'folder' => 'Vendas']);

    expect(adminSources(Dataset::class, ['folder' => 'CRM']))->toBe(['crm'])
        ->and(adminSources(Dataset::class, ['folder' => '']))->toBe(['root']);
});

it('narrows by connection, status and access', function (): void {
    $connection = DbConnection::factory()->create();
    Dataset::factory()->create(['name' => 'other_connection']);
    Dataset::factory()->for($connection, 'connection')->create(['name' => 'inactive', 'is_active' => false]);
    Dataset::factory()->for($connection, 'connection')->access(SourceAccess::Free)->create(['name' => 'free']);
    Dataset::factory()->for($connection, 'connection')->access(SourceAccess::Open)->create(['name' => 'open']);

    expect(adminSources(Dataset::class, ['connectionId' => $connection->id]))->toBe(['inactive', 'free', 'open'])
        ->and(adminSources(Dataset::class, ['status' => SourceStatus::Inactive]))->toBe(['inactive'])
        ->and(adminSources(Dataset::class, ['status' => SourceStatus::Active, 'connectionId' => $connection->id]))->toBe(['free', 'open'])
        ->and(adminSources(Dataset::class, ['access' => SourceAccess::Free]))->toBe(['free']);
});
