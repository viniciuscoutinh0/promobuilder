<?php

declare(strict_types=1);

use App\Livewire\Admin\Users\Index;
use App\Models\User;
use Livewire\Livewire;

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.users.index'))->assertOk();
});

it('filters users by search', function (): void {
    User::factory()->create(['name' => 'Carla Mendes']);
    User::factory()->create(['name' => 'Diego Ramos']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->set('filters.search', 'carla')
        ->assertSee('Carla Mendes')
        ->assertDontSee('Diego Ramos');
});

it('stops serving the list to an admin demoted while the page is open', function (): void {
    $admin = User::factory()->admin()->create();
    $component = Livewire::actingAs($admin)->test(Index::class);

    $admin->update(['is_admin' => false]);

    $component->set('filters.search', 'x')->assertForbidden();
});
