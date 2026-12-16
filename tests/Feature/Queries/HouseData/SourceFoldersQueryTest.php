<?php

declare(strict_types=1);

use App\Enums\GrantableKind;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\SourceFolder;
use App\Queries\HouseData\SourceFoldersQuery;

it('lists the folders of one kind of source by name, empty ones too, with how many each holds', function (): void {
    Dataset::factory()->count(2)->inFolder('Vendas')->create();
    Dataset::factory()->inFolder('2024')->create();
    Dataset::factory()->create();
    SourceFolder::factory()->create(['kind' => GrantableKind::Dataset, 'name' => 'CRM']);
    NamedQuery::factory()->inFolder('Estoque')->create();

    expect(app(SourceFoldersQuery::class)->handle(GrantableKind::Dataset))->toBe([
        ['name' => '2024', 'total' => 1],
        ['name' => 'CRM', 'total' => 0],
        ['name' => 'Vendas', 'total' => 2],
    ]);
});
