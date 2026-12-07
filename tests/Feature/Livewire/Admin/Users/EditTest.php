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
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('users::changed');

    expect($user->refresh()->can_create_projects)->toBeTrue();
});

it('denies non-admins', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Edit::class)->assertForbidden();
});
