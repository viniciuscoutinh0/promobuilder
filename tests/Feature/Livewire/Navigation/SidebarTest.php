<?php

declare(strict_types=1);

use App\Livewire\Navigation\Sidebar;
use App\Models\Project;
use App\Models\ProjectDataGrant;
use App\Models\User;
use Livewire\Livewire;

it('shows admins how many data access requests wait for them', function (): void {
    ProjectDataGrant::factory()->count(2)->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Sidebar::class)
        ->assertSeeHtml('data-pending-grants="2"');
});

it('shows no request count when nothing waits or to people who are not admins', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Sidebar::class)
        ->assertDontSeeHtml('data-pending-grants');

    ProjectDataGrant::factory()->create();

    Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
        ->assertDontSeeHtml('data-pending-grants')
        ->assertDontSeeHtml('data-admin-navigation');
});

it('lists the five most recent projects and searches all of them', function (): void {
    $user = User::factory()->create();
    foreach (range(1, 6) as $day) {
        Project::factory()->for($user, 'owner')->create(['name' => "Projeto {$day}", 'updated_at' => now()->subDays($day)]);
    }

    Livewire::actingAs($user)->test(Sidebar::class)
        ->assertSeeHtml('data-recent-projects')
        ->assertSeeHtmlInOrder(['data-recent-projects', 'Projeto 1', 'Projeto 5', 'Buscar projetos', 'Projeto 6'])
        ->assertSee('Pesquisar');
});

it('is part of every page of the app', function (): void {
    $this->actingAs(User::factory()->create())->get(route('projects.index'))
        ->assertSeeLivewire(Sidebar::class);
});

it('starts collapsed on the project page only', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Sidebar::class, ['compact' => true])
        ->assertSeeHtml("notify('desktopCollapsed')");

    Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
        ->assertDontSeeHtml("notify('desktopCollapsed')");
});
