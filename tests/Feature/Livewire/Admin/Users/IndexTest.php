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

it('shows the nakanos each user has left', function (): void {
    User::factory()->create(['name' => 'Carla Mendes', 'nakanos' => 12500]);

    Livewire::actingAs(User::factory()->admin()->create(['nakanos' => 0]))->test(Index::class)
        ->assertSeeInOrder(['Carla Mendes', '12.500']);
});
