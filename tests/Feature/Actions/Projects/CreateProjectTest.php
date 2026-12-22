<?php

declare(strict_types=1);

use App\Actions\Projects\CreateProject;
use App\Enums\HostKind;
use App\Enums\ProjectKind;
use App\Enums\VersionSource;
use App\Jobs\BuildVersionJob;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

usesTemporaryWorkspaces();

it('creates the project with its owner, repository and first version', function (): void {
    Queue::fake([BuildVersionJob::class]);
    $owner = User::factory()->creator()->create();

    $project = app(CreateProject::class)->handle($owner, 'Painel de Vendas', ProjectKind::App);

    expect($project->slug)->toBe('painel-de-vendas')
        ->and($project->public_id)->toMatch('/^[0-9a-z]{26}$/')
        ->and($owner->can('restoreAppData', $project))->toBeTrue()
        ->and($project->currentVersion->number)->toBe(1)
        ->and($project->currentVersion->source)->toBe(VersionSource::Template)
        ->and($project->currentVersion->commit_sha)->toBe(app(ProjectWorkspace::class)->head($project));
    Queue::assertPushed(BuildVersionJob::class);
});

it('gives each project a unique slug', function (): void {
    Queue::fake([BuildVersionJob::class]);
    Project::factory()->create(['slug' => 'painel']);

    $project = app(CreateProject::class)->handle(User::factory()->create(), 'Painel', ProjectKind::App);

    expect($project->slug)->toBe('painel-2');
});

it('keeps the slug a valid subdomain of the published app, unique suffix included', function (): void {
    Queue::fake([BuildVersionJob::class]);
    $name = str_repeat('Relatório consolidado de vendas por loja ', 3);
    $first = app(CreateProject::class)->handle(User::factory()->create(), $name, ProjectKind::App);

    $second = app(CreateProject::class)->handle(User::factory()->create(), $name, ProjectKind::App);

    // What the {slug} of the published app's host accepts.
    expect($first->slug)->toMatch('/^'.HostKind::App->subdomainPattern().'$/')
        ->and($second->slug)->toMatch('/^'.HostKind::App->subdomainPattern().'$/')
        ->and($second->slug)->not->toBe($first->slug);
});

it('runs tests and lint in the builds of new projects', function (): void {
    Queue::fake([BuildVersionJob::class]);

    $project = app(CreateProject::class)->handle(User::factory()->create(), 'Painel', ProjectKind::App);

    expect($project->buildRunsChecks())->toBeTrue();
});

it('creates an app from the app template by default', function (): void {
    Queue::fake([BuildVersionJob::class]);

    $project = app(CreateProject::class)->handle(User::factory()->create(), 'Painel', ProjectKind::App);

    expect($project->kind)->toBe(ProjectKind::App)
        ->and(File::exists(app(ProjectWorkspace::class)->path($project).'/src/App.tsx'))->toBeTrue()
        ->and(File::exists(app(ProjectWorkspace::class)->path($project).'/src/deck.ts'))->toBeFalse();
});

it('creates a presentation from the deck template', function (): void {
    Queue::fake([BuildVersionJob::class]);

    $project = app(CreateProject::class)->handle(User::factory()->create(), 'Resultado semanal', ProjectKind::Deck);

    expect($project->kind)->toBe(ProjectKind::Deck)
        ->and(File::exists(app(ProjectWorkspace::class)->path($project).'/src/deck.ts'))->toBeTrue()
        ->and($project->currentVersion->number)->toBe(1);
});

it('never gives the address of a deleted project to a new one', function (): void {
    Queue::fake([BuildVersionJob::class]);
    Project::factory()->create(['slug' => 'painel'])->delete();

    expect(app(CreateProject::class)->handle(User::factory()->create(), 'Painel', ProjectKind::App)->slug)->toBe('painel-2');
});
