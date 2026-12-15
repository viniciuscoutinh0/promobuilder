<?php

declare(strict_types=1);

use App\Actions\Analytics\RecordPageView;
use App\Models\AppPageView;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Carbon\CarbonImmutable;

function recordView(Project $project, User $user, string $path, string $at): void
{
    app(RecordPageView::class)->handle($project, $user, $path, CarbonImmutable::parse($at));
}

it('records a page view with the person department and the day in São Paulo', function (): void {
    $project = Project::factory()->create();
    $user = User::factory()->create(['department' => 'Comercial']);

    // 01:30 UTC is still the day before in São Paulo.
    recordView($project, $user, '/pedidos', '2026-12-15 01:30:00');

    $view = AppPageView::query()->sole();
    expect($view->project_id)->toBe($project->id)
        ->and($view->user_id)->toBe($user->id)
        ->and($view->department)->toBe('Comercial')
        ->and($view->path)->toBe('/pedidos')
        ->and($view->day)->toBe('2026-12-14')
        ->and($view->starts_visit)->toBeTrue();
});

it('starts a new visit after 30 minutes without a view, per person and app', function (): void {
    $project = Project::factory()->create();
    $user = User::factory()->create();
    $other = User::factory()->create();

    recordView($project, $user, '/', '2026-12-15 12:00:00');
    recordView($project, $user, '/a', '2026-12-15 12:29:00');
    recordView($project, $other, '/', '2026-12-15 12:29:30');
    recordView($project, $user, '/b', '2026-12-15 13:00:00');
    recordView(Project::factory()->create(), $user, '/', '2026-12-15 13:01:00');

    expect(AppPageView::query()->orderBy('id')->pluck('starts_visit')->all())->toBe([true, false, true, true, true]);
});

it('never counts the people of the project', function (): void {
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    recordView($project, $project->owner, '/', '2026-12-15 12:00:00');
    recordView($project, $viewer, '/', '2026-12-15 12:00:00');

    expect(AppPageView::query()->count())->toBe(0);
});

it('groups the paths of one page', function (string $given, string $stored): void {
    recordView(Project::factory()->create(), User::factory()->create(), $given, '2026-12-15 12:00:00');

    expect(AppPageView::query()->sole()->path)->toBe($stored);
})->with([
    'query and hash' => ['/pedidos?status=aberto#topo', '/pedidos'],
    'number' => ['/pedidos/123', '/pedidos/:id'],
    'uuid' => ['/clientes/3f2a9c1e-8b7d-4e6f-9a0b-1c2d3e4f5a6b/notas', '/clientes/:id/notas'],
    'ulid' => ['/lojas/01JX9Z3K8QW7E5R4T2Y1U0P6AB', '/lojas/:id'],
    'trailing slash' => ['/pedidos/', '/pedidos'],
    'no leading slash' => ['pedidos', '/pedidos'],
    'empty' => ['', '/'],
    'words stay' => ['/relatorio-mensal/vendas', '/relatorio-mensal/vendas'],
]);

it('cuts a very long path', function (): void {
    recordView(Project::factory()->create(), User::factory()->create(), '/'.str_repeat('a', 600), '2026-12-15 12:00:00');

    expect(mb_strlen(AppPageView::query()->sole()->path))->toBe(255);
});
