<?php

declare(strict_types=1);

use App\Livewire\Projects\Index;
use App\Models\Project;
use App\Models\User;
use Livewire\Livewire;

it('lists the user\'s projects only', function (): void {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create(['name' => 'Meu Painel']);
    Project::factory()->create(['name' => 'Projeto Alheio']);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('Meu Painel')
        ->assertDontSee('Projeto Alheio');
});

it('links to the new project screen for people who create projects', function (): void {
    Livewire::actingAs(User::factory()->creator()->create())->test(Index::class)
        ->assertSeeHtml(route('projects.create'));

    Livewire::actingAs(User::factory()->create())->test(Index::class)
        ->assertDontSeeHtml(route('projects.create'));
});
