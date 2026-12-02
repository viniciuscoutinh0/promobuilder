<?php

declare(strict_types=1);

use App\Livewire\Admin\Users\Edit;
use App\Models\User;
use Livewire\Livewire;

it('saves access changes and notifies the list', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Edit::class)
        ->call('onShow', $user->id)
        ->set('form.can_create_projects', true)
        ->set('form.daily_token_limit', 300000)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('users::changed');

    expect($user->refresh()->can_create_projects)->toBeTrue()->and($user->daily_token_limit)->toBe(300000);
});

it('takes the daily quota written with dots or spaces, as the list shows it', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Edit::class)
        ->call('onShow', $user->id)
        ->set('form.daily_token_limit', '1.500 000')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh()->daily_token_limit)->toBe(1500000);
});

it('rejects a negative quota', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Edit::class)
        ->call('onShow', User::factory()->create()->id)
        ->set('form.daily_token_limit', -1)
        ->call('save')
        ->assertHasErrors(['form.daily_token_limit']);
});

it('denies non-admins', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Edit::class)->assertForbidden();
});

it('treats an empty quota as the platform default', function (): void {
    $user = User::factory()->create(['daily_token_limit' => 100]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Edit::class)
        ->call('onShow', $user->id)
        ->set('form.daily_token_limit', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh()->daily_token_limit)->toBeNull();
});
