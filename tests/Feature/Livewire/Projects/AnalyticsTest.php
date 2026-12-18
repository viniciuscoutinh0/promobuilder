<?php

declare(strict_types=1);

use App\Enums\ProjectSection;
use App\Livewire\Projects\Analytics;
use App\Livewire\Projects\Canvas;
use App\Models\AppPageView;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;

function viewedApp(): Project
{
    $project = Project::factory()->create(['slug' => 'vendas']);
    $project->update(['published_version_id' => Version::factory()->for($project)->create()->id]);
    foreach (User::factory()->count(3)->create(['department' => 'Comercial']) as $user) {
        AppPageView::query()->create(['project_id' => $project->id, 'user_id' => $user->id, 'department' => 'Comercial', 'path' => '/pedidos', 'day' => now('America/Sao_Paulo')->toDateString(), 'starts_visit' => true, 'viewed_at' => now()]);
    }

    return $project->refresh();
}

it('is the first section of Mais for the owner, editors and admins, never for viewers', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    foreach ([$project->owner, $editor, User::factory()->admin()->create()] as $user) {
        expect(Livewire::actingAs($user)->test(Canvas::class, ['project' => $project])->get('sections')[0])->toBe(ProjectSection::Analytics);
    }

    expect(Livewire::actingAs($viewer)->test(Canvas::class, ['project' => $project])->get('sections'))->not->toContain(ProjectSection::Analytics);
    Livewire::actingAs($viewer)->test(Analytics::class, ['project' => $project])->assertForbidden();
});

it('shows the visits, people, pages and department tabs of the published app', function (): void {
    Livewire::actingAs(($project = viewedApp())->owner)->test(Analytics::class, ['project' => $project])
        ->assertSee('vendas.apps.test')
        ->assertSee('Comercial')
        ->assertSee('/pedidos')
        ->assertSee('Não conta quem participa do projeto')
        ->set('metric', 'people')
        ->assertSet('metric', 'people')
        ->set('department', 'Comercial')
        ->assertSet('department', 'Comercial')
        ->set('days', 30)
        ->assertSet('days', 30);
});

it('keeps the period, metric and tab to known values', function (): void {
    Livewire::actingAs(($project = viewedApp())->owner)->test(Analytics::class, ['project' => $project])
        ->set('days', 365)->assertSet('days', 7)
        ->set('metric', 'nada')->assertSet('metric', 'visits')
        ->set('department', 'Jurídico')->assertSee('Todos');
});

it('asks to publish first, and says when nothing was counted yet', function (): void {
    $project = Project::factory()->create();
    Livewire::actingAs($project->owner)->test(Analytics::class, ['project' => $project])
        ->assertSee('Publique o app para medir as visitas.');

    $project->update(['published_version_id' => Version::factory()->for($project)->create()->id]);
    Livewire::actingAs($project->owner)->test(Analytics::class, ['project' => $project->refresh()])
        ->assertSee('Nenhuma visita nos últimos 7 dias')
        ->assertSee('próxima versão publicada');
});

it('leaves the pages out of a deck', function (): void {
    $project = viewedApp();
    $project->update(['kind' => 'deck']);

    Livewire::actingAs($project->owner)->test(Analytics::class, ['project' => $project->refresh()])
        ->assertDontSee('/pedidos')
        ->assertSee('Comercial');
});

it('draws the chart for page views of a visit that started before the period', function (): void {
    $project = Project::factory()->create();
    $project->update(['published_version_id' => Version::factory()->for($project)->create()->id]);
    AppPageView::query()->create(['project_id' => $project->id, 'user_id' => User::factory()->create()->id, 'department' => null, 'path' => '/', 'day' => now('America/Sao_Paulo')->toDateString(), 'starts_visit' => false, 'viewed_at' => now()]);

    Livewire::actingAs($project->owner)->test(Analytics::class, ['project' => $project->refresh()])
        ->assertDontSee('Nenhuma visita');
});

it('shows the anonymous visitors of a public app next to people', function (): void {
    $project = viewedApp();
    Livewire::actingAs($project->owner)->test(Analytics::class, ['project' => $project])->assertDontSee('sem login');
    AppPageView::query()->create(['project_id' => $project->id, 'user_id' => null, 'visitor' => 'x', 'department' => null, 'path' => '/', 'day' => now('America/Sao_Paulo')->toDateString(), 'starts_visit' => true, 'viewed_at' => now()]);

    Livewire::actingAs($project->owner)->test(Analytics::class, ['project' => $project])->assertSee('+ 1 sem login');
});
