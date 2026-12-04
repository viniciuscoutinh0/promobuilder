<?php

declare(strict_types=1);

use App\Enums\DbDriver;
use App\Livewire\Admin\Connections;
use App\Models\DbConnection;
use App\Models\User;
use Livewire\Livewire;

it('creates and edits a connection without showing the password back', function (): void {
    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Connections::class)
        ->call('create')
        ->set('form.name', 'ERP')
        ->set('form.driver', DbDriver::Sqlsrv->value)
        ->set('form.host', 'sql01.internal')
        ->set('form.port', 1433)
        ->set('form.database', 'Erp')
        ->set('form.username', 'pb_ro')
        ->set('form.password', 's3cret')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('ERP')
        ->assertDontSee('s3cret');

    $connection = DbConnection::query()->sole();

    $component->call('edit', $connection->id)
        ->assertSet('form.password', '')
        ->set('form.host', 'sql02.internal')
        ->call('save')
        ->assertHasNoErrors();

    expect($connection->refresh()->host)->toBe('sql02.internal');
});

it('requires a password for a new SQL Server connection', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Connections::class)
        ->call('create')
        ->set('form.name', 'ERP')
        ->set('form.host', 'sql01.internal')
        ->set('form.database', 'Erp')
        ->set('form.username', 'pb_ro')
        ->call('save')
        ->assertHasErrors(['form.password']);
});

it('tests a connection', function (): void {
    $ok = DbConnection::factory()->sqlite(houseSqlite())->create();
    $broken = DbConnection::factory()->sqlite('/nonexistent/x.sqlite')->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Connections::class)
        ->call('test', $ok->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === 'Conexão funcionando.')
        ->call('test', $broken->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_starts_with($params['slots']['text'], 'Não foi possível conectar'));
});

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.connections'))->assertForbidden();
});
