<?php

declare(strict_types=1);

use App\Actions\Projects\CreateProject;
use App\Enums\ProjectRole;
use App\Enums\VersionSource;
use App\Jobs\BuildVersionJob;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\Queue;

usesTemporaryWorkspaces();

it('creates the project with its owner, repository and first version', function (): void {
    Queue::fake([BuildVersionJob::class]);
    $owner = User::factory()->creator()->create();

    $project = app(CreateProject::class)->handle($owner, 'Painel de Vendas');

    expect($project->slug)->toBe('painel-de-vendas')
        ->and($project->public_id)->toMatch('/^[0-9a-z]{26}$/')
        ->and($project->members()->sole()->role)->toBe(ProjectRole::Owner)
        ->and($project->currentVersion->number)->toBe(1)
        ->and($project->currentVersion->source)->toBe(VersionSource::Template)
        ->and($project->currentVersion->commit_sha)->toBe(app(ProjectWorkspace::class)->head($project));
    Queue::assertPushed(BuildVersionJob::class);
});

it('gives each project a unique slug', function (): void {
    Queue::fake([BuildVersionJob::class]);
    Project::factory()->create(['slug' => 'painel']);

    $project = app(CreateProject::class)->handle(User::factory()->create(), 'Painel');

    expect($project->slug)->toBe('painel-2');
});

it('keeps the slug a valid subdomain of the published app, unique suffix included', function (): void {
    Queue::fake([BuildVersionJob::class]);
    $name = str_repeat('Relatório consolidado de vendas por loja ', 3);
    $first = app(CreateProject::class)->handle(User::factory()->create(), $name);

    $second = app(CreateProject::class)->handle(User::factory()->create(), $name);

    // A DNS label: what the {slug} of the published app's host accepts (routes/apps.php).
    expect($first->slug)->toMatch('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/')
        ->and($second->slug)->toMatch('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/')
        ->and($second->slug)->not->toBe($first->slug);
});

it('runs tests and lint in the builds of new projects', function (): void {
    Queue::fake([BuildVersionJob::class]);

    $project = app(CreateProject::class)->handle(User::factory()->create(), 'Painel');

    expect($project->buildRunsChecks())->toBeTrue();
});
