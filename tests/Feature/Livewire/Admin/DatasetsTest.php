<?php

declare(strict_types=1);

use App\Enums\GrantableKind;
use App\Enums\SourceAccess;
use App\Livewire\Admin\Datasets;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\SourceFolder;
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
    Dataset::factory()->inFolder('CRM')->create(['label' => 'Pedidos do CRM']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->assertSee(['Na raiz', 'CRM', '2 datasets'])
        ->assertDontSee('Pedidos do CRM')
        ->call('openFolder', 'CRM')
        ->assertSet('folder', 'CRM')
        ->assertSeeInOrder(['Datasets', 'CRM', 'Pedidos do CRM'])
        ->assertDontSee('Na raiz');
});

it('searches across every folder from the root', function (): void {
    Dataset::factory()->inFolder('CRM')->create(['label' => 'Pedidos do CRM']);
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

it('creates an empty folder and shows it at the root', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->set('newFolder', '  Vendas ')
        ->call('createFolder')
        ->assertHasNoErrors()
        ->assertSee('Vendas');

    expect(SourceFolder::query()->sole())->name->toBe('Vendas')->kind->toBe(GrantableKind::Dataset);
});

it('refuses a folder name that is blank or already taken', function (string $name): void {
    SourceFolder::factory()->create(['name' => 'Vendas']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->set('newFolder', $name)
        ->call('createFolder')
        ->assertHasErrors(['newFolder']);
})->with(['blank' => [' '], 'taken' => ['Vendas'], 'taken in other case' => ['vendas']]);

it('moves a dropped dataset into a folder and back to the root', function (): void {
    $dataset = Dataset::factory()->create(['label' => 'Pedidos']);
    SourceFolder::factory()->create(['name' => 'CRM']);

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('moveToFolder', $dataset->id, 'CRM')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === '“Pedidos” foi para CRM.')
        ->assertDontSee('Pedidos');

    expect($dataset->refresh()->folder)->toBe('CRM');

    $page->call('moveToFolder', $dataset->id, '')->assertSee('Pedidos');

    expect($dataset->refresh()->folder)->toBeNull();
});

it('only moves into a folder that exists, and says so', function (): void {
    $dataset = Dataset::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('moveToFolder', $dataset->id, 'Inventada')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === 'Essa pasta não existe mais.');

    expect($dataset->refresh()->folder)->toBeNull();
});

it('deletes the open folder and goes back to the root with its datasets', function (): void {
    Dataset::factory()->inFolder('CRM')->create(['label' => 'Pedidos do CRM']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('openFolder', 'CRM')
        ->call('deleteFolder')
        ->assertSet('folder', '')
        ->assertSee('Pedidos do CRM');

    expect(SourceFolder::query()->count())->toBe(0);
});

it('keeps the search out of the folder, so typing never resets the open folder', function (): void {
    Dataset::factory()->inFolder('CRM')->create(['label' => 'Pedidos do CRM']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('openFolder', 'CRM')
        ->set('filters.search', 'pedidos')
        ->assertSet('folder', 'CRM')
        ->assertSee('Resultados para “pedidos” em CRM');
});

it('labels the folders and the loose datasets as two groups at the root', function (): void {
    Dataset::factory()->create(['label' => 'Solto']);
    Dataset::factory()->inFolder('CRM')->create();
    SourceFolder::factory()->create(['name' => 'Arquivo']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->assertSeeInOrder(['Pastas', 'Arquivo', 'Vazia', 'CRM', '1 dataset', 'Sem pasta', 'Solto']);
});

it('offers to create a dataset inside an empty folder', function (): void {
    SourceFolder::factory()->create(['name' => 'Arquivo']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Datasets::class)
        ->call('openFolder', 'Arquivo')
        ->assertSee(['Pasta vazia', 'Novo dataset nesta pasta']);
});
