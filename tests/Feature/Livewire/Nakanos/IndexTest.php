<?php

declare(strict_types=1);

use App\Enums\NakanoTransactionKind;
use App\Livewire\Nakanos\Index;
use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\User;
use Livewire\Livewire;

it('shows the person their balance and only their own movements', function (): void {
    $user = User::factory()->create(['nakanos' => 1988]);
    $answer = Message::factory()->assistant()->create();
    NakanoTransaction::factory()->for($user)->create(['amount' => -12, 'kind' => NakanoTransactionKind::Answer, 'message_id' => $answer->id]);
    NakanoTransaction::factory()->for($user)->create(['amount' => 500, 'reason' => 'Projeto do trimestre']);
    NakanoTransaction::factory()->create(['amount' => 77, 'reason' => 'De outra pessoa']);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('1.988 nakanos')
        ->assertSee('Resposta do agente')
        ->assertSee($answer->project->name)
        ->assertSee('Projeto do trimestre')
        ->assertDontSee('De outra pessoa');
});

it('is reachable by anyone signed in', function (): void {
    $this->actingAs(User::factory()->create())->get(route('nakanos.index'))->assertOk();
    auth()->logout();
    $this->get(route('nakanos.index'))->assertRedirect(route('login'));
});
