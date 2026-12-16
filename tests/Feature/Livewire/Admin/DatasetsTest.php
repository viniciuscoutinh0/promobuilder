<?php

declare(strict_types=1);

use App\Enums\SourceAccess;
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

    expect(array_keys(Dataset::query()->sole()->columnTypes()))->toBe(['id', 'nome']);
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

it('saves the access flags, with a restricted source always global', function (bool $restricted, bool $global, SourceAccess $access): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('create')
        ->set('form.db_connection_id', $connection->id)
        ->set('form.source', 'produtos')
        ->set('form.name', 'produtos')
        ->set('form.label', 'Produtos')
        ->set('form.is_restricted', $restricted)
        ->set('form.is_global', $global)
        ->call('save')
        ->assertHasNoErrors();

    expect(Dataset::query()->sole()->access())->toBe($access);
})->with([
    'restricted' => [true, false, SourceAccess::Approval],
    'free' => [false, false, SourceAccess::Free],
    'open' => [false, true, SourceAccess::Open],
]);

it('marks the sources that need no approval in the list', function (): void {
    Dataset::factory()->access(SourceAccess::Free)->create();
    Dataset::factory()->access(SourceAccess::Open)->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->assertSee(['Livre', 'Global']);
});

it('shows the folders at the root and only the datasets outside them', function (): void {
    Dataset::factory()->create(['label' => 'Na raiz']);
    Dataset::factory()->create(['label' => 'Pedidos do CRM', 'folder' => 'CRM']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->assertSee(['Na raiz', 'CRM', '2 datasets'])
        ->assertDontSee('Pedidos do CRM')
        ->call('openFolder', 'CRM')
        ->assertSet('filters.folder', 'CRM')
        ->assertSee('Pedidos do CRM')
        ->assertDontSee('Na raiz');
});

it('searches across every folder from the root', function (): void {
    Dataset::factory()->create(['label' => 'Pedidos do CRM', 'folder' => 'CRM']);
    Dataset::factory()->create(['label' => 'Estoque']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->set('filters.search', 'pedidos')
        ->assertSee(['Resultados para “pedidos”', 'Pedidos do CRM'])
        ->assertDontSee('Estoque');
});

it('filters by status and clears the filters', function (): void {
    Dataset::factory()->create(['label' => 'Ligado']);
    Dataset::factory()->create(['label' => 'Desligado', 'is_active' => false]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->set('filters.status', 'inactive')
        ->assertSee(['Desligado', 'Limpar filtros'])
        ->assertDontSee('Ligado')
        ->call('clearFilters')
        ->assertSee(['Ligado', 'Desligado']);
});

it('creates a dataset in the open folder', function (): void {
    $connection = DbConnection::factory()->sqlite(houseSqlite())->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('openFolder', 'Vendas')
        ->call('create')
        ->assertSet('form.folder', 'Vendas')
        ->set('form.db_connection_id', $connection->id)
        ->set('form.source', 'produtos')
        ->set('form.name', 'produtos')
        ->set('form.label', 'Produtos')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Produtos');
});
