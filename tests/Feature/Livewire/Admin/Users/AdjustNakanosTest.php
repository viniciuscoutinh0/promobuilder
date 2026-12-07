<?php

declare(strict_types=1);

use App\Enums\NakanoTransactionKind;
use App\Livewire\Admin\Users\AdjustNakanos;
use App\Models\User;
use Livewire\Livewire;

it('adds or removes nakanos with the reason and the admin who did it, and notifies the list', function (): void {
    $user = User::factory()->create(['nakanos' => 100]);
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)->test(AdjustNakanos::class)
        ->call('onShow', $user->id)
        ->set('amount', '1.000')
        ->set('reason', 'Projeto do trimestre')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('users::changed');

    $transaction = $user->nakanoTransactions()->sole();
    expect($user->refresh()->nakanos)->toBe(1100)
        ->and($transaction->kind)->toBe(NakanoTransactionKind::TopUp)
        ->and($transaction->created_by)->toBe($admin->id)
        ->and($transaction->reason)->toBe('Projeto do trimestre');

    Livewire::actingAs($admin)->test(AdjustNakanos::class)
        ->call('onShow', $user->id)
        ->set('direction', 'remove')
        ->set('amount', '200')
        ->call('save');

    expect($user->refresh()->nakanos)->toBe(900);
});

it('refuses zero or no amount', function (string $amount): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(AdjustNakanos::class)
        ->call('onShow', User::factory()->create()->id)
        ->set('amount', $amount)
        ->call('save')
        ->assertHasErrors('amount');
})->with(['0', '', 'muito', '-200', '1.5', '1.2.3']);

it('adds again after removing, since every opening starts on Adicionar', function (): void {
    $user = User::factory()->create(['nakanos' => 100]);

    Livewire::actingAs(User::factory()->admin()->create())->test(AdjustNakanos::class)
        ->set('direction', 'remove')
        ->call('onShow', $user->id)
        ->assertSet('direction', 'add')
        ->set('amount', '50')
        ->call('save');

    expect($user->refresh()->nakanos)->toBe(150);
});

it('refuses a direction other than adding or removing', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(AdjustNakanos::class)
        ->call('onShow', User::factory()->create()->id)
        ->set('direction', 'double')
        ->set('amount', '10')
        ->call('save')
        ->assertHasErrors('direction');
});

it('denies non-admins', function (): void {
    Livewire::actingAs(User::factory()->create())->test(AdjustNakanos::class)->assertForbidden();
});
