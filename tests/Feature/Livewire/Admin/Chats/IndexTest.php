<?php

declare(strict_types=1);

use App\Enums\NakanoTransactionKind;
use App\Livewire\Admin\Chats\Index;
use App\Models\AiModel;
use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\Project;
use App\Models\User;
use Livewire\Livewire;

it('lists the turns with their cost and the totals', function (): void {
    $model = AiModel::factory()->create(['input_price' => '1', 'output_price' => '1']);
    $project = Project::factory()->create(['name' => 'Estoque Nordeste']);
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie a tela de reposição']);
    Message::factory()->for($project)->assistant()->create(['ai_provider_id' => $model->ai_provider_id, 'model' => $model->name, 'input_tokens' => 2_000_000]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->assertSee('Crie a tela de reposição')
        ->assertSee('Estoque Nordeste')
        ->assertSee('US$'."\u{a0}".'2,00')
        ->assertSee('1 turno')
        ->assertSeeHtml(route('admin.chats.show', Message::query()->where('role', 'assistant')->sole()->id));
});

it('warns about answers of a model without price', function (): void {
    Message::factory()->assistant()->create(['model' => 'gpt-sem-preco', 'input_tokens' => 10]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->assertSee('1 resposta sem preço')
        ->assertSee('gpt-sem-preco')
        ->assertSee('Sem preço');
});

it('goes back to the first page when a filter changes, and clears the filters but the period', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->set('paginators.page', 3)
        ->set('filters.kind', 'fix')
        ->assertSet('paginators.page', 1)
        ->set('filters.days', '7')
        ->call('clearFilters')
        ->assertSet('filters.kind', '')
        ->assertSet('filters.days', '7');
});

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.chats.index'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.chats.index'))->assertOk();
});

it('shows the nakanos each turn charged and their total', function (): void {
    $answer = Message::factory()->assistant()->create();
    NakanoTransaction::factory()->create(['amount' => -1, 'kind' => NakanoTransactionKind::Answer, 'message_id' => $answer->id]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->assertSeeInOrder(['Custo', '1 nakano', 'Quando', '1 nakano']);
});

it('groups the filters in a menu that counts the ones in use', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->assertSeeHtml('data-active-filters="0"')
        ->set('filters.kind', 'fix')
        ->set('filters.problems', true)
        ->set('filters.days', '7')
        ->assertSeeHtml('data-active-filters="2"');
});

it('names the filters in use in the heading of the list, so they show without opening the menu', function (): void {
    $ana = User::factory()->create(['name' => 'Ana Souza']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->assertSee('Todos os turnos')
        ->set('filters.user', (string) $ana->id)
        ->set('filters.kind', 'fix')
        ->set('filters.problems', true)
        ->assertSee('Ana Souza · Correção · Só com erro ou correção')
        ->assertDontSee('Todos os turnos');
});

it('lists the projects with their totals and opens the chats of the one picked', function (): void {
    $estoque = Project::factory()->create(['name' => 'Estoque Nordeste']);
    $vendas = Project::factory()->create(['name' => 'Painel de Vendas']);
    Message::factory()->for($estoque)->create(['user_id' => $estoque->owner_id, 'content' => 'Crie a tela de reposição']);
    Message::factory()->for($estoque)->assistant()->create();
    Message::factory()->for($vendas)->create(['user_id' => $vendas->owner_id, 'content' => 'Mostre as vendas por loja']);
    Message::factory()->for($vendas)->assistant()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->assertSeeInOrder(['Todos os projetos', '2 turnos', 'Painel de Vendas', '1 turno', 'Estoque Nordeste', '1 turno'])
        ->assertSee('Mostre as vendas por loja')
        ->set('paginators.page', 2)
        ->call('selectProject', $estoque->id)
        ->assertSet('filters.project', (string) $estoque->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Crie a tela de reposição')
        ->assertDontSee('Mostre as vendas por loja')
        ->assertSee('Painel de Vendas')
        ->set('filters.kind', 'fix')
        ->call('clearFilters')
        ->assertSet('filters.project', (string) $estoque->id)
        ->call('selectProject', null)
        ->assertSet('filters.project', '');
});

it('keeps the open project in the list when the period leaves it without turns', function (): void {
    $project = Project::factory()->create(['name' => 'Estoque Nordeste']);
    Message::factory()->for($project)->assistant()->create(['created_at' => now()->subDays(10)]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->call('selectProject', $project->id)
        ->set('filters.days', '1')
        ->assertSeeHtmlInOrder(['chat-project-all', 'chat-project-'.$project->id, 'aria-current="true"', 'Estoque Nordeste', '0 turnos']);
});

it('counts the turns of a deleted project under its name', function (): void {
    $project = Project::factory()->create(['name' => 'Estoque']);
    Message::factory()->for($project)->assistant()->create();
    $project->delete();

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->call('selectProject', $project->id);

    expect($page->instance()->openProjectName)->toBe('Estoque')
        ->and($page->instance()->allProjects['turns'])->toBe(1)
        ->and($page->instance()->totals->answers)->toBe(1);
});
