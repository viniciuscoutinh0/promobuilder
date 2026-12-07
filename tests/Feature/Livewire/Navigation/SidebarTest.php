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
        ->assertSeeHtml('Acessos, 2 pedidos aguardando');
});

it('shows no request count when nothing waits or to people who are not admins', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Sidebar::class)
        ->assertDontSeeHtml('pedidos aguardando');

    ProjectDataGrant::factory()->create();

    Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
        ->assertDontSeeHtml('pedidos aguardando')
        ->assertDontSeeHtml(route('admin.grants'));
});

it('lists the five most recent projects and searches all of them', function (): void {
    $user = User::factory()->create();
    foreach (range(1, 6) as $day) {
        Project::factory()->for($user, 'owner')->create(['name' => "Projeto {$day}", 'updated_at' => now()->subDays($day)]);
    }

    Livewire::actingAs($user)->test(Sidebar::class)
        ->assertSeeInOrder(['Recentes', 'Projeto 1', 'Projeto 5', 'Buscar projetos', 'Projeto 6']);
});

it('groups the admin pages into people, data and the AI agent', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Sidebar::class)
        ->assertSeeInOrder(['Admin', 'Pessoas', 'Usuários', 'Grupos', 'Dados', 'Conexões', 'Datasets', 'Queries', 'Acessos', 'Agente de IA', 'Modelos de IA', 'Habilidades', 'Análise dos chats', 'Feedback']);
});
