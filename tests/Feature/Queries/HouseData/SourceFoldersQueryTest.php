<?php

declare(strict_types=1);

use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Queries\HouseData\SourceFoldersQuery;

it('lists the folders of one kind of source by name, with how many each holds', function (): void {
    Dataset::factory()->count(2)->create(['folder' => 'Vendas']);
    Dataset::factory()->create(['folder' => 'CRM']);
    Dataset::factory()->create(['folder' => '2024']);
    Dataset::factory()->create(['folder' => null]);
    NamedQuery::factory()->create(['folder' => 'Estoque']);

    expect(app(SourceFoldersQuery::class)->handle(Dataset::class))->toBe([
        ['name' => '2024', 'total' => 1],
        ['name' => 'CRM', 'total' => 1],
        ['name' => 'Vendas', 'total' => 2],
    ]);
});
