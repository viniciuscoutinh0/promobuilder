<?php

declare(strict_types=1);

use App\Livewire\Admin\Chats\Show;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use Livewire\Livewire;

it('shows the request, the steps with their tokens, the tool arguments and the chat history', function (): void {
    $project = Project::factory()->create(['name' => 'Estoque']);
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie a tela de reposição']);
    $answer = Message::factory()->for($project)->assistant()->create([
        'content' => 'Criei a tela.',
        'model' => 'gpt-6.1-sol',
        'activity' => [
            ['type' => 'thought', 'text' => 'Preciso ver os arquivos.'],
            ['type' => 'tool', 'name' => 'write_file', 'label' => 'Editando src/App.tsx', 'ok' => false, 'arguments' => '{"path":"src/App.tsx"}'],
            ['type' => 'step', 'input' => 12345, 'output' => 678, 'cache_read' => 9000, 'cache_write' => null, 'reasoning' => 40],
            ['type' => 'text', 'text' => 'Criei a tela.'],
        ],
    ]);
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Mude a cor do botão']);
    Message::factory()->for($project)->assistant()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer->id])
        ->assertSee('Crie a tela de reposição')
        ->assertSee('Preciso ver os arquivos.')
        ->assertSee('Chamada 1 ao modelo')
        ->assertSee('12.345')
        ->assertSee('{"path":"src/App.tsx"}', escape: true)
        ->assertSee('write_file')
        ->assertSee('1 com falha')
        ->assertSee('Mude a cor do botão')
        ->assertSee('2 turnos');
});

it('shows the error of a failed answer', function (): void {
    $answer = Message::factory()->assistant()->create(['status' => 'failed', 'error' => 'provider down']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer->id])
        ->assertSee('provider down');
});

it('is a 404 for a request or an unknown id, and only reachable by admins', function (): void {
    $request = Message::factory()->create();
    $answer = Message::factory()->assistant()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.chats.show', $request->id))->assertNotFound();
    $this->actingAs($admin)->get(route('admin.chats.show', 999_999))->assertNotFound();
    $this->actingAs($admin)->get(route('admin.chats.show', $answer->id))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('admin.chats.show', $answer->id))->assertForbidden();
});
