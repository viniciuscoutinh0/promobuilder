<?php

use App\Actions\Auth\ExchangeHostCode;
use App\Actions\Auth\IssueHostCode;
use App\Actions\Versions\RecordVersion;
use App\Enums\HostKind;
use App\Enums\VersionSource;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/**
 * Gives every test of the calling file its own empty workspaces folder, deleted after the test.
 */
function usesTemporaryWorkspaces(): void
{
    beforeEach(function (): void {
        $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid('', true);
        config()->set('promobuilder.workspaces_path', $this->workspacesPath);
    });

    afterEach(function (): void {
        File::deleteDirectory($this->workspacesPath);
    });
}

/**
 * A project whose repository holds the template, recorded as its first version. Fake the build
 * queue first: recording a version queues its build.
 */
function projectFromTemplate(): Project
{
    $project = Project::factory()->create();
    app(RecordVersion::class)->handle($project, app(ProjectWorkspace::class)->initialize($project), VersionSource::Template);

    return $project->refresh();
}

/**
 * A SQLite file standing in for a house SQL Server database: products and sales tables.
 */
function houseSqlite(): string
{
    $path = tempnam(sys_get_temp_dir(), 'house-').'.sqlite';
    $pdo = new PDO('sqlite:'.$path);
    $pdo->exec('create table produtos (id integer primary key, nome text, preco numeric, ativo integer, custo numeric)');
    $pdo->exec('create view produtos_ativos as select id, nome from produtos where ativo = 1');
    $pdo->exec('create table vendas (id integer primary key, loja integer, total numeric, dia text)');
    $pdo->exec("insert into produtos (id, nome, preco, ativo, custo) values (1, 'Dipirona', 9.9, 1, 3), (2, 'Vitamina C', 25.5, 1, 10), (3, 'Protetor', 59.9, 0, 30), (4, 'Dorflex', 14.5, 1, 5)");
    $pdo->exec("insert into vendas (loja, total, dia) values (1, 100, '2026-11-01'), (1, 50, '2026-11-02'), (2, 70, '2026-11-01')");

    return $path;
}

/**
 * Session for $user on a host of $project, as the browser would hold it after /__pb/auth.
 */
function hostSession(HostKind $host, Project $project, ?User $user = null): string
{
    $code = app(IssueHostCode::class)->handle($host, $project, $user ?? $project->owner);

    return app(ExchangeHostCode::class)->handle($host, $project, $code)->token;
}

function previewToken(Project $project, ?User $user = null): string
{
    return hostSession(HostKind::Preview, $project, $user);
}

function apiUrl(Project $project, string $path): string
{
    return "http://{$project->public_id}.preview.test/_api{$path}";
}

/**
 * Request builder acting as the app's own page, signed in through the preview.
 */
function asApp(Project $project, ?User $user = null): TestCase
{
    return test()->withCredentials()->withUnencryptedCookie('pb_preview', previewToken($project, $user))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json']);
}
