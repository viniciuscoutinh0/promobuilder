<?php

declare(strict_types=1);

use App\Enums\NakanoTransactionKind;
use App\Livewire\Admin\Chats\Show;
use App\Models\AiModel;
use App\Models\Message;
use App\Models\NakanoTransaction;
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

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer])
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

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer])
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

it('totals the cost of every turn of the project', function (): void {
    $model = AiModel::factory()->create(['input_price' => '1', 'output_price' => '1']);
    $project = Project::factory()->create();
    $priced = ['ai_provider_id' => $model->ai_provider_id, 'model' => $model->name, 'input_tokens' => 1_000_000, 'output_tokens' => 0];
    $answer = Message::factory()->for($project)->assistant()->create($priced);
    Message::factory()->for($project)->assistant()->create([...$priced, 'created_at' => now()->subYear()]);
    Message::factory()->assistant()->create($priced);

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer])
        ->assertSet('projectCost', 2.0);
});

it('measures the answer from its creation to when it finished', function (): void {
    $answer = Message::factory()->assistant()->create(['created_at' => '2026-12-01 10:00:00', 'finished_at' => '2026-12-01 10:02:05', 'updated_at' => '2026-12-03 09:00:00']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer])
        ->assertSee('2min 5s');
});

it('says the project has no price instead of a cost per turn', function (): void {
    $answer = Message::factory()->assistant()->create(['model' => 'gpt-sem-preco', 'input_tokens' => 10]);

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer])
        ->assertSeeTextInOrder(['Total do projeto:', 'sem preço']);

    preg_match('#<aside\b.*?(<ol\b.*?</ol>)#s', $page->html(), $history);
    expect($history[1])->not->toContain('Modelo sem preço cadastrado');
});

it('shows the nakanos the answer charged', function (): void {
    $answer = Message::factory()->assistant()->create();
    NakanoTransaction::factory()->create(['amount' => -9, 'kind' => NakanoTransactionKind::Answer, 'message_id' => $answer->id]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer])
        ->assertSee('9 nakanos');
});

it('goes back to the analysis with the project of the turn open', function (): void {
    $answer = Message::factory()->assistant()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer])
        ->assertSeeHtml(e(route('admin.chats.index', ['filters' => ['project' => $answer->project_id]])));
});

it('shows a turn of a deleted project without a link to it', function (): void {
    $project = Project::factory()->create(['name' => 'Estoque']);
    $answer = Message::factory()->for($project)->assistant()->create();
    $project->delete();

    Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['answer' => $answer])
        ->assertSee('Estoque')
        ->assertDontSee('Abrir o projeto');
});
