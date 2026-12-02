<?php

declare(strict_types=1);

use App\Enums\ProjectScope;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Queries\Projects\ProjectsForUserQuery;

it('lists only projects the user is a member of, most recently updated first', function (): void {
    $user = User::factory()->create();
    $older = Project::factory()->for($user, 'owner')->create(['updated_at' => now()->subDay()]);
    $shared = Project::factory()->create(['updated_at' => now()]);
    ProjectMember::factory()->viewer()->for($shared)->for($user)->create();
    Project::factory()->create();

    $projects = app(ProjectsForUserQuery::class)->handle($user);

    expect($projects->pluck('id')->all())->toBe([$shared->id, $older->id]);
});

it('finds projects by part of the name, ignoring case', function (): void {
    $user = User::factory()->create();
    $painel = Project::factory()->for($user, 'owner')->create(['name' => 'Painel de Vendas']);
    Project::factory()->for($user, 'owner')->create(['name' => 'Checklist de Loja']);

    expect(app(ProjectsForUserQuery::class)->handle($user, ' painel ')->pluck('id')->all())->toBe([$painel->id]);
});

it('splits the projects the person owns from the ones shared with them', function (): void {
    $user = User::factory()->create();
    $mine = Project::factory()->for($user, 'owner')->create();
    $shared = Project::factory()->create();
    ProjectMember::factory()->viewer()->for($shared)->for($user)->create();

    expect(app(ProjectsForUserQuery::class)->handle($user, scope: ProjectScope::Mine)->pluck('id')->all())->toBe([$mine->id])
        ->and(app(ProjectsForUserQuery::class)->handle($user, scope: ProjectScope::Shared)->pluck('id')->all())->toBe([$shared->id]);
});
