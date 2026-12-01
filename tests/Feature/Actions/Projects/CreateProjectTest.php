<?php

declare(strict_types=1);

use App\Actions\Projects\CreateProject;
use App\Enums\ProjectRole;
use App\Enums\VersionSource;
use App\Jobs\BuildVersionJob;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->workspacesPath);
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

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

it('keeps the slug short enough to be a subdomain of the published app', function (): void {
    Queue::fake([BuildVersionJob::class]);
    $name = 'Relatório consolidado de vendas por loja região e categoria de produto do trimestre';

    $project = app(CreateProject::class)->handle(User::factory()->create(), $name);

    expect(strlen($project->slug))->toBeLessThanOrEqual(50)
        ->and($project->slug)->toMatch('/^[a-z0-9]+(-[a-z0-9]+)*$/');
});

it('marks new projects with the template version whose builds run tests and lint', function (): void {
    Queue::fake([BuildVersionJob::class]);

    $project = app(CreateProject::class)->handle(User::factory()->create(), 'Painel');

    expect($project->template_version)->toBe(Project::CHECKED_TEMPLATE_VERSION)
        ->and($project->buildRunsChecks())->toBeTrue();
});
