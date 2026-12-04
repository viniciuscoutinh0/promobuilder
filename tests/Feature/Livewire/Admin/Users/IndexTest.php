<?php

declare(strict_types=1);

use App\Livewire\Admin\Users\Index;
use App\Models\User;
use Livewire\Livewire;

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.users.index'))->assertOk();
});

it('filters users by search and titles the list with it', function (): void {
    User::factory()->create(['name' => 'Carla Mendes']);
    User::factory()->create(['name' => 'Diego Ramos']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->assertSee('Todos os usuários')
        ->set('filters.search', 'carla')
        ->assertSee(['Resultados para “carla”', 'Carla Mendes'])
        ->assertDontSee('Diego Ramos');
});

it('survives a hand-edited filter in the URL', function (array $query): void {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.users.index', $query))
        ->assertOk()
        ->assertSee('Todos os usuários');
})->with([
    'no search key' => [['filters' => ['foo' => '1']]],
    'search as an array' => [['filters' => ['search' => ['x']]]],
]);

it('stops serving the list to an admin demoted while the page is open', function (): void {
    $admin = User::factory()->admin()->create();
    $component = Livewire::actingAs($admin)->test(Index::class);

    $admin->update(['is_admin' => false]);

    $component->set('filters.search', 'x')->assertForbidden();
});

it('shows the daily token limit each user really has', function (): void {
    config(['promobuilder.default_daily_token_limit' => 200000]);
    User::factory()->create(['name' => 'Carla Mendes', 'daily_token_limit' => 50000]);
    User::factory()->create(['name' => 'Diego Ramos', 'daily_token_limit' => null]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
        ->assertSee('/ 50.000')
        ->assertSee('/ 200.000 (padrão)');
});
