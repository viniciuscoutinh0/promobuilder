<?php

declare(strict_types=1);

use App\Actions\Versions\BuildVersion;
use App\Enums\AppEnvironment;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\VersionSource;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppSchema;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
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

it('keeps the build log when the build fails', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'failure' => 'code', 'log' => 'Cannot find module'])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_log)->toBe('Cannot find module');
});

it('does not rebuild a version that already finished', function (): void {
    Http::fake();
    $version = Version::factory()->create();

    app(BuildVersion::class)->handle($version);

    Http::assertNothingSent();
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
]);

it('keeps why the build failed and never sends a builder fault to the agent', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'failure' => 'internal', 'log' => 'EACCES: permission denied'])]);
    $version = Version::factory()->pendingBuild()->create(['source' => VersionSource::Chat]);
    $version->update(['created_by' => $version->project->owner_id]);

    app(BuildVersion::class)->handle($version->refresh());

    expect($version->refresh()->build_failure)->toBe(BuildFailure::Internal);
    Queue::assertNothingPushed();
});

it('asks the agent to fix type errors reported by the builder', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $log = "Type check failed (tsc):\nsrc/pages/Index.tsx(12,7): error TS2322: Type 'string' is not assignable to type 'number'.";
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'failure' => 'typecheck', 'log' => $log])]);
    $version = Version::factory()->pendingBuild()->create(['source' => VersionSource::Chat]);
    $version->update(['created_by' => $version->project->owner_id]);

    app(BuildVersion::class)->handle($version->refresh());

    $prompt = Message::query()->where('role', MessageRole::User->value)->sole();
    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($prompt->kind)->toBe(MessageKind::Autofix)
        ->and($prompt->content)->toContain('src/pages/Index.tsx(12,7): error TS2322');
    Queue::assertPushed(GenerateChangeJob::class);
});

it('stores the app manifest of a successful build', function (): void {
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => '',
        'appConfig' => '{"tables": {}}',
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded)
        ->and($version->app_config)->toBe(['tables' => [], 'queries' => []]);
});

it('fails the build when the app manifest is invalid, so the agent fixes it', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => 'built in 2s',
        'appConfig' => '{"tables": {"tasks": {"access": "public"}}}',
    ])]);
    $version = Version::factory()->pendingBuild()->create();
    $version->update(['created_by' => $version->project->owner_id]);

    app(BuildVersion::class)->handle($version->refresh());

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_log)->toContain('app.config.json')->toContain('Table "tasks" needs "access"')
        ->and($version->app_config)->toBeNull();
    Queue::assertPushed(GenerateChangeJob::class);
});

describe('app database', function (): void {
    beforeEach(function (): void {
        $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
        config()->set('promobuilder.app_databases.path', $this->databasesPath);
    });

    afterEach(function (): void {
        File::deleteDirectory($this->databasesPath);
    });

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
