<?php

declare(strict_types=1);

use App\Actions\Versions\BuildVersion;
use App\Enums\AppEnvironment;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Events\VersionUpdated;
use App\Jobs\CaptureProjectThumbnailJob;
use App\Jobs\GenerateChangeJob;
use App\Models\DataGrant;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppSchema;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('services.builder.url', 'http://builder.test');
});

it('marks the version as built when the builder succeeds', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded)
        ->and($version->build_log)->toBeNull()
        ->and($version->built_at)->not->toBeNull();
});

it('tells the page when the build starts and when it ends', function (): void {
    Event::fake([VersionUpdated::class]);
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    $statuses = Event::dispatched(VersionUpdated::class)->map(fn (array $event): BuildStatus => $event[0]->update->buildStatus)->all();
    expect($statuses)->toBe([BuildStatus::Building, BuildStatus::Succeeded]);
});

it('keeps the build log and why the build failed', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'failure' => 'typecheck', 'log' => 'Cannot find module'])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_failure)->toBe(BuildFailure::TypeCheck)
        ->and($version->build_log)->toBe('Cannot find module');
});

it('starts an automatic fix when a build made by the agent fails', function (VersionSource $source, bool $expected): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'failure' => 'code', 'log' => 'boom'])]);
    $version = Version::factory()->pendingBuild()->create(['source' => $source]);
    $version->update(['created_by' => $version->project->owner_id]);

    app(BuildVersion::class)->handle($version->refresh());

    $expected
        ? Queue::assertPushed(GenerateChangeJob::class)
        : Queue::assertNothingPushed();
})->with([
    'chat' => [VersionSource::Chat, true],
    'autofix' => [VersionSource::Autofix, true],
    'manual' => [VersionSource::Manual, false],
    'restore' => [VersionSource::Restore, false],
    'spec approval' => [VersionSource::Spec, false],
]);

it('stores the app manifest of a successful build', function (): void {
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => '',
        'appConfig' => '{"tables": {}}',
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded)
        ->and($version->app_config)->toBe(['tables' => [], 'queries' => [], 'roles' => []]);
});

it('fails the build as a code failure when the app manifest is invalid, so the agent fixes it', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => 'built in 2s',
        'appConfig' => '{"tables": {"tasks": {"access": "public"}}}',
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_failure)->toBe(BuildFailure::Code)
        ->and($version->build_log)->toContain('app.config.json')->toContain('Table "tasks" needs "access"')
        ->and($version->app_config)->toBeNull();
});

it('freezes the email templates of a successful build in the version', function (): void {
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => '',
        'emails' => ['aviso.html' => '<p>Oi {{nome}}</p><script>x()</script>', 'aviso.json' => '{"subject": "Aviso", "variables": {"nome": "string"}}'],
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded)
        ->and($version->emailTemplate('aviso'))->html->toBe('<p>Oi {{nome}}</p>')->subject->toBe('Aviso')
        ->and($version->emailTemplate('outro'))->toBeNull()
        ->and(array_keys($version->emailTemplates()))->toBe(['aviso']);
});

it('fails the build as a code failure when an email template is invalid, before touching the database', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => 'built in 2s',
        'emails' => ['aviso.html' => '<p>Oi {{nome}}</p>', 'aviso.json' => '{"subject": "Aviso"}'],
        'db' => ['migrations' => ['001_tasks.sql' => 'CREATE TABLE tasks (id INTEGER PRIMARY KEY);'], 'queries' => []],
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_failure)->toBe(BuildFailure::Code)
        ->and($version->build_log)->toContain('Invalid email template emails/aviso.html: {{nome}} is not declared')
        ->and($version->email_templates)->toBeNull()
        ->and($version->app_migrations)->toBeNull();
});

it('freezes the routines of a successful build in the version', function (): void {
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => '',
        'appConfig' => '{"tables": {}}',
        'db' => ['migrations' => [], 'queries' => ['vendas_do_dia.sql' => 'SELECT 1 AS total']],
        'emails' => ['aviso.html' => '<p>{{total}}</p>', 'aviso.json' => '{"subject": "Aviso", "variables": {"total": "number"}}'],
        'routines' => ['resumo-diario.json' => json_encode([
            'schedule' => ['frequency' => 'daily', 'time' => '07:30'],
            'read' => ['query' => 'vendas_do_dia'],
            'actions' => [['email' => ['template' => 'aviso', 'to' => ['time@promofarma.com.br'], 'vars' => ['total' => '{{count}}']]]],
        ])],
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded)
        ->and(array_keys($version->routines()))->toBe(['resumo-diario'])
        ->and($version->routine('resumo-diario')?->schedule->summary())->toBe('Todo dia às 07:30')
        ->and($version->routine('outra'))->toBeNull();
});

it('fails the build as a code failure when a routine is invalid', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => '',
        'routines' => ['resumo.json' => '{"schedule": {"frequency": "daily", "time": "07:30"}, "read": {"table": "pedidos"}, "actions": []}'],
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_failure)->toBe(BuildFailure::Code)
        ->and($version->build_log)->toContain('Invalid routine routines/resumo.json: table "pedidos" is not in app.config.json')
        ->and($version->routines)->toBeNull();
});

it('fails the build when a routine reads company data the project has not got', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => '',
        'emails' => ['aviso.html' => '<p>Oi</p>', 'aviso.json' => '{"subject": "Aviso"}'],
        'routines' => ['estoque.json' => json_encode([
            'schedule' => ['frequency' => 'daily', 'time' => '07:30'],
            'read' => ['companyQuery' => 'estoque_por_loja'],
            'actions' => [['email' => ['template' => 'aviso', 'to' => ['time@promofarma.com.br']]]],
        ])],
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_log)->toContain('estoque_por_loja');
});

describe('app database', function (): void {
    usesTemporaryAppDatabases();

    it('builds a presentation with a read-only table and an app with every access', function (string $kind, string $config): void {
        $tables = 'CREATE TABLE metas (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT) STRICT;';
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'appConfig' => $config, 'db' => ['migrations' => [
            '001_metas.sql' => $tables,
            '002_tarefas.sql' => str_replace('metas', 'tarefas', $tables),
            '003_avisos.sql' => str_replace('metas', 'avisos', $tables),
        ]]])]);
        $version = Version::factory()->for(Project::factory()->state(['kind' => $kind]))->pendingBuild()->create();

        app(BuildVersion::class)->handle($version);

        expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded);
    })->with([
        'deck' => ['deck', '{"tables": {"metas": {"access": "read-only"}, "tarefas": {"access": "read-only"}, "avisos": {"access": "read-only"}}}'],
        'app' => ['app', '{"tables": {"metas": {"access": "read-only"}, "tarefas": {"access": "per-user"}, "avisos": {"access": "shared"}}}'],
    ]);

    $tasks = 'CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;';

    it('applies the migrations to the preview database and keeps them for publishing', function () use ($tasks): void {
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '',
            'appConfig' => '{"tables": {"tasks": {"access": "per-user"}}}',
            'db' => ['migrations' => ['001_tasks.sql' => $tasks], 'queries' => ['minhas.sql' => 'SELECT title FROM tasks WHERE owner_id = :current_user']],
        ])]);
        $version = Version::factory()->pendingBuild()->create();

        app(BuildVersion::class)->handle($version);

        $version->refresh();
        $db = app(AppDatabase::class)->connect($version->project, AppEnvironment::Preview);
        expect($version->build_status)->toBe(BuildStatus::Succeeded)
            ->and($version->app_migrations)->toBe([['name' => '001_tasks.sql', 'sql' => $tasks]])
            ->and($version->app_config['queries']['minhas'])->toBe(['sql' => 'SELECT title FROM tasks WHERE owner_id = :current_user', 'params' => []])
            ->and(array_keys(app(AppSchema::class)->tables($db)))->toBe(['tasks']);
    });

    it('fails the build with a message for the agent when the database does not match', function (array $db, string $config, string $message): void {
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'appConfig' => $config, 'db' => $db])]);
        $version = Version::factory()->pendingBuild()->create(['source' => VersionSource::Manual]);

        app(BuildVersion::class)->handle($version);

        expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
            ->and($version->build_log)->toContain('Database:')->toContain($message);
    })->with([
        'statement not allowed' => [['migrations' => ['001_x.sql' => 'PRAGMA writable_schema = ON;']], '{}', 'not allowed'],
        'table not created' => [['migrations' => []], '{"tables": {"tasks": {"access": "shared"}}}', 'tasks'],
        'query with schema prefix' => [['migrations' => ['001_tasks.sql' => $tasks], 'queries' => ['todas.sql' => 'SELECT * FROM main.tasks']], '{"tables": {"tasks": {"access": "per-user"}}}', 'schema name'],
        'managed table without updated_by' => [['migrations' => ['001_tasks.sql' => $tasks]], '{"roles": {"ti": "TI"}, "tables": {"tasks": {"access": "per-user", "managedBy": "ti"}}}', 'needs the column "updated_by INTEGER"'],
        'matched column missing' => [['migrations' => ['001_tasks.sql' => str_replace('title TEXT NOT NULL', 'title TEXT NOT NULL, updated_by INTEGER', $tasks)]], '{"tables": {"tasks": {"access": "per-user", "managedBy": [{"match": {"gestor": "user.email"}}]}}}', 'matches in "managedBy" or "viewedBy" columns it does not have: gestor'],
        'manager column missing' => [['migrations' => ['001_tasks.sql' => str_replace('title TEXT NOT NULL', 'title TEXT NOT NULL, updated_by INTEGER', $tasks)]], '{"roles": {"ti": "TI"}, "tables": {"tasks": {"access": "per-user", "managedBy": "ti", "managerColumns": ["status"]}}}', 'columns it does not have: status'],
    ]);

    it('keeps the preview schema unchanged when the build fails its database checks', function () use ($tasks): void {
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'appConfig' => '{"tables": {"tasks": {"access": "shared"}, "missing": {"access": "shared"}}}',
            'db' => ['migrations' => ['001_tasks.sql' => $tasks]]])]);
        $version = Version::factory()->pendingBuild()->create(['source' => VersionSource::Manual]);

        app(BuildVersion::class)->handle($version);

        $db = app(AppDatabase::class)->connect($version->project, AppEnvironment::Preview);
        expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
            ->and(app(AppSchema::class)->tables($db))->toBe([]);
    });

    it('creates no database for apps without data', function (): void {
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);
        $version = Version::factory()->pendingBuild()->create();

        app(BuildVersion::class)->handle($version);

        expect(app(AppDatabase::class)->exists($version->project, AppEnvironment::Preview))->toBeFalse();
    });
});

it('asks for tests and lint in the build of projects created from the current template', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);
    $version = Version::factory()->pendingBuild()->create();
    $version->project->update(['template_version' => Project::CHECKED_TEMPLATE_VERSION]);

    app(BuildVersion::class)->handle($version);

    Http::assertSent(fn (Request $request): bool => $request['checks'] === true);
});

it('keeps older projects on the type check alone', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);
    $version = Version::factory()->pendingBuild()->create();
    $version->project->update(['template_version' => 1]);

    app(BuildVersion::class)->handle($version);

    Http::assertSent(fn (Request $request): bool => $request['checks'] === false);
});

describe('presentation data', function (): void {
    it('fails a presentation that names company data the project may not use, so the agent fixes it', function (): void {
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'dataSources' => ['queries' => ['vendas_por_semana', 'margem'], 'datasets' => ['lojas']]])]);
        $version = Version::factory()->for(Project::factory()->deck())->pendingBuild()->create();
        $query = NamedQuery::factory()->create(['name' => 'vendas_por_semana']);
        DataGrant::factory()->approved()->for($version->project->owner)->for($query, 'grantable')->create();

        app(BuildVersion::class)->handle($version);

        expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
            ->and($version->build_failure)->toBe(BuildFailure::Code)
            ->and($version->build_log)->toContain('"margem"')
            ->and($version->build_log)->toContain('"lojas"')
            ->and($version->build_log)->not->toContain('"vendas_por_semana"');
    });

    it('builds a presentation whose company data is all approved', function (): void {
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'dataSources' => ['queries' => ['vendas_por_semana'], 'datasets' => []]])]);
        $version = Version::factory()->for(Project::factory()->deck())->pendingBuild()->create();
        $query = NamedQuery::factory()->create(['name' => 'vendas_por_semana']);
        DataGrant::factory()->approved()->for($version->project->owner)->for($query, 'grantable')->create();

        app(BuildVersion::class)->handle($version);

        expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded);
    });

    it('fails a presentation that declares a table it may not have, so the agent fixes it', function (string $access): void {
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'appConfig' => "{\"tables\": {\"metas\": {\"access\": \"{$access}\"}}}"])]);
        $version = Version::factory()->for(Project::factory()->deck())->pendingBuild()->create();

        app(BuildVersion::class)->handle($version);

        expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
            ->and($version->build_failure)->toBe(BuildFailure::Code)
            ->and($version->build_log)->toContain("Table \"metas\" is \"{$access}\", and a deck only allows \"read-only\" tables.")
            ->and($version->app_config)->toBeNull();
    })->with(['per-user', 'shared']);

    it("leaves an app's company data to the gateway", function (): void {
        Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'dataSources' => ['queries' => ['margem'], 'datasets' => []]])]);
        $version = Version::factory()->pendingBuild()->create();

        app(BuildVersion::class)->handle($version);

        expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded);
    });
});

it('photographs a successful build for the project card, and never a failed one', function (): void {
    Queue::fake([CaptureProjectThumbnailJob::class]);
    Http::fake(['builder.test/build' => Http::sequence()->push(['ok' => true, 'log' => ''])->push(['ok' => false, 'failure' => 'code', 'log' => 'erro'])]);
    $built = Version::factory()->pendingBuild()->create();
    $broken = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($built);
    app(BuildVersion::class)->handle($broken);

    Queue::assertPushed(CaptureProjectThumbnailJob::class, 1);
    Queue::assertPushed(CaptureProjectThumbnailJob::class, fn (CaptureProjectThumbnailJob $job): bool => $job->versionId === $built->id);
});
