<?php

declare(strict_types=1);

use App\Models\DbConnection;
use App\Models\NamedQuery;

it('describes the columns of the queries saved before they were described', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();
    $pending = NamedQuery::factory()->for($connection, 'connection')->create(['sql' => 'select id, nome from produtos', 'parameters' => [], 'columns' => null]);
    $described = NamedQuery::factory()->for($connection, 'connection')->create(['sql' => 'select id from produtos', 'parameters' => [], 'columns' => [['name' => 'x', 'type' => 'string']]]);
    $offline = NamedQuery::factory()->for(DbConnection::factory()->sqlite('/nao/existe.sqlite')->create(), 'connection')->create(['parameters' => [], 'columns' => null]);

    $this->artisan('promobuilder:describe-queries')
        ->expectsOutputToContain('1 de 2')
        ->assertSuccessful();

    expect($pending->refresh()->columns)->toBe([['name' => 'id', 'type' => 'integer'], ['name' => 'nome', 'type' => 'string']])
        ->and($described->refresh()->columns)->toBe([['name' => 'x', 'type' => 'string']])
        ->and($offline->refresh()->columns)->toBeNull();
});
