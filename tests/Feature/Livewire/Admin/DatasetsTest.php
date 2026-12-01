<?php

declare(strict_types=1);

use App\Livewire\Admin\Datasets;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\User;
use Livewire\Livewire;

it('creates a dataset from a table and chosen columns', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('create')
        ->set('form.db_connection_id', $connection->id)
        ->assertSee('produtos_ativos')
        ->set('form.source', 'produtos')
        ->assertSee('custo')
        ->set('form.columns', ['id', 'nome'])
        ->set('form.name', 'produtos')
        ->set('form.label', 'Produtos')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Produtos');

    expect(Dataset::query()->sole()->columns)->toBe([['name' => 'id', 'type' => 'integer'], ['name' => 'nome', 'type' => 'string']]);
});

it('requires an api name in the SDK format', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('create')
        ->set('form.db_connection_id', $connection->id)
        ->set('form.source', 'produtos')
        ->set('form.columns', ['id'])
        ->set('form.name', 'Produtos Ativos')
        ->set('form.label', 'Produtos')
        ->call('save')
        ->assertHasErrors(['form.name']);
});

it('shows why the database refused', function (): void {
    $connection = DbConnection::factory()->sqlite('/nonexistent/x.sqlite')->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('create')
        ->set('form.db_connection_id', $connection->id)
        ->assertHasErrors(['form.db_connection_id']);
});

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.datasets'))->assertForbidden();
});
