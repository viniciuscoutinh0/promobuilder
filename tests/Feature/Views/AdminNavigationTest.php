<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectDataGrant;
use App\Models\User;

it('shows admins how many data access requests wait for them', function (): void {
    ProjectDataGrant::factory()->count(2)->create();
    ProjectDataGrant::factory()->approved()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('projects.index'))
        ->assertSeeHtml('data-pending-grants="2"');
});

it('shows no request count when nothing waits or to people who are not admins', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('projects.index'))
        ->assertDontSeeHtml('data-pending-grants');

    ProjectDataGrant::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('projects.index'))
        ->assertDontSeeHtml('data-pending-grants');
});

it('lists the recent projects in the sidebar and admin links only for admins', function (): void {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create(['name' => 'Painel de Vendas']);

    $this->actingAs($user)->get(route('projects.index'))
        ->assertSeeHtml('data-recent-projects')
        ->assertSee('Painel de Vendas')
        ->assertSee('Pesquisar')
        ->assertDontSeeHtml('data-admin-navigation');

    $this->actingAs(User::factory()->admin()->create())->get(route('projects.index'))
        ->assertSeeHtml('data-admin-navigation');
});
