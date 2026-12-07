<?php

declare(strict_types=1);

use App\Enums\NakanoTransactionKind;
use App\Livewire\Admin\Nakanos;
use App\Models\Message;
use App\Models\NakanoSettings;
use App\Models\NakanoTransaction;
use App\Models\User;
use Livewire\Livewire;

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.nakanos'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.nakanos'))->assertOk();
});

it('changes the initial balance of new people', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Nakanos::class)
        ->assertSet('initial', '2000')
        ->set('initial', '1.500')
        ->call('saveSettings')
        ->assertHasNoErrors();

    expect(NakanoSettings::current()->initial_nakanos)->toBe(1500);
});

it('refuses a negative initial balance', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Nakanos::class)
        ->set('initial', '-1')
        ->call('saveSettings')
        ->assertHasErrors('initial');
});

it('lists every movement with who, what and the answer that spent it, filtered by person', function (): void {
    $ana = User::factory()->create(['name' => 'Ana Souza']);
    $answer = Message::factory()->assistant()->create();
    NakanoTransaction::factory()->for($ana)->create(['amount' => -12, 'kind' => NakanoTransactionKind::Answer, 'message_id' => $answer->id]);
    NakanoTransaction::factory()->for(User::factory()->create(['name' => 'Bruno Lima']))->create(['amount' => 300, 'reason' => 'Projeto novo']);

    Livewire::actingAs(User::factory()->admin()->create(['name' => 'Admin']))->test(Nakanos::class)
        ->assertSee('Ana Souza')
        ->assertSee('Resposta do agente')
        ->assertSee('-12')
        ->assertSeeHtml(route('admin.chats.show', $answer->id))
        ->assertSee('Projeto novo')
        ->set('filters.user', (string) $ana->id)
        ->assertDontSee('Projeto novo');
});
