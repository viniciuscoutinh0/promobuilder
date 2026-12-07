<?php

declare(strict_types=1);

use App\Enums\NakanoTransactionKind;
use App\Livewire\Nakanos\Balance;
use App\Livewire\Navigation\Sidebar;
use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\User;
use Livewire\Livewire;

it('shows the person their balance and their own latest movements', function (): void {
    $user = User::factory()->create(['nakanos' => 1988]);
    $answer = Message::factory()->assistant()->create();
    NakanoTransaction::factory()->for($user)->create(['amount' => -12, 'kind' => NakanoTransactionKind::Answer, 'message_id' => $answer->id]);
    NakanoTransaction::factory()->for($user)->create(['amount' => 500, 'reason' => 'Projeto do trimestre']);
    NakanoTransaction::factory()->create(['amount' => 77, 'reason' => 'De outra pessoa']);

    Livewire::actingAs($user)->test(Balance::class)
        ->assertSee('1.988 nakanos')
        ->assertSee($answer->project->name)
        ->assertSee('Projeto do trimestre')
        ->assertDontSee('De outra pessoa');
});

it('refreshes the balance when an answer ends', function (): void {
    $user = User::factory()->create(['nakanos' => 1240]);

    $balance = Livewire::actingAs($user)->test(Balance::class)->assertSee('1.240 nakanos');
    $user->update(['nakanos' => 5]);

    $balance->dispatch('nakanos-changed')->assertSee('5 nakanos');
});

it('tells the person whose nakanos ran out how to get more, in the menu and in the card', function (): void {
    Livewire::actingAs(User::factory()->create(['nakanos' => 0]))->test(Balance::class)
        ->assertSee('Acabou')
        ->assertSee('Seus nakanos acabaram. Peça mais a um admin.');

    Livewire::actingAs(User::factory()->create(['nakanos' => 10]))->test(Balance::class)
        ->assertDontSee('Acabou')
        ->assertDontSee('Seus nakanos acabaram');
});

it('sits in the menu of everyone signed in', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
        ->assertSeeLivewire(Balance::class);
});
