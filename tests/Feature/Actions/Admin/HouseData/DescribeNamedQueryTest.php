<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\DescribeNamedQuery;
use App\Exceptions\HouseData\HouseDataException;
use App\Models\DbConnection;
use App\Models\NamedQuery;

it('stores the columns its database describes', function (): void {
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')
        ->create(['sql' => 'select id, nome from produtos', 'parameters' => [], 'columns' => null]);

    app(DescribeNamedQuery::class)->handle($query);

    expect($query->refresh()->columns)->toBe([['name' => 'id', 'type' => 'integer'], ['name' => 'nome', 'type' => 'string']]);
});

it('leaves the columns unknown while its database cannot answer', function (): void {
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite('/nao/existe.sqlite')->create(), 'connection')
        ->create(['parameters' => [], 'columns' => null]);

    expect(fn () => app(DescribeNamedQuery::class)->handle($query))->toThrow(HouseDataException::class);
    expect($query->refresh()->columns)->toBeNull();
});
