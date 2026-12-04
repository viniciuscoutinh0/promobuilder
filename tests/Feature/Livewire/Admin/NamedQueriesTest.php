<?php

declare(strict_types=1);

use App\Livewire\Admin\NamedQueries;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Models\User;
use Livewire\Livewire;

it('creates a named query with parameters detected from the SQL', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(NamedQueries::class)
        ->call('create')
        ->set('form.db_connection_id', $connection->id)
        ->set('form.name', 'vendas_por_loja')
        ->set('form.label', 'Vendas por loja')
        ->set('form.sql', 'select loja, sum(total) as total from vendas where loja = :loja and dia >= :inicio group by loja')
        ->call('detectParameters')
        ->assertSet('form.parameters', [
            ['name' => 'loja', 'type' => 'string', 'required' => true],
            ['name' => 'inicio', 'type' => 'string', 'required' => true],
        ])
        ->set('form.parameters.0.type', 'integer')
        ->set('form.parameters.1.type', 'date')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('vendas_por_loja');

    expect(NamedQuery::query()->sole()->parameters)->toBe([
        ['name' => 'loja', 'type' => 'integer', 'required' => true],
        ['name' => 'inicio', 'type' => 'date', 'required' => true],
    ]);
});

it('shows why the SQL was refused', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(NamedQueries::class)
        ->call('create')
        ->set('form.db_connection_id', $connection->id)
        ->set('form.name', 'apaga')
        ->set('form.label', 'Apaga')
        ->set('form.sql', 'delete from vendas')
        ->call('save')
        ->assertHasErrors(['form.sql'])
        ->assertSee('A query precisa ser uma única leitura (SELECT ou WITH): deve começar com SELECT ou WITH.');

    expect(NamedQuery::query()->count())->toBe(0);
});

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.queries'))->assertForbidden();
});
