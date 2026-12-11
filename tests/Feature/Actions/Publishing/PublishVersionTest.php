<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Enums\AppEnvironment;
use App\Exceptions\Publishing\BuildNotPublishable;
use App\Exceptions\Publishing\ProductionMigrationFailed;
use App\Exceptions\Publishing\PublishNeedsConfirmation;
use App\Models\Project;
use App\Models\Version;
use App\Queries\AppData\AppDatabaseSnapshotsQuery;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppSchema;

it('points the published app at the version and records the deployment', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['number' => 3]);

    $deployment = app(PublishVersion::class)->handle($version, $project->owner);

    expect($project->refresh()->published_version_id)->toBe($version->id)
        ->and($deployment->project_id)->toBe($project->id)
        ->and($deployment->version_id)->toBe($version->id)
        ->and($deployment->published_by)->toBe($project->owner->id);
});

it('refuses a version whose build did not succeed', function (string $state): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->{$state}()->create();

    expect(fn () => app(PublishVersion::class)->handle($version, $project->owner))
        ->toThrow(BuildNotPublishable::class);

    expect($project->refresh()->published_version_id)->toBeNull()
        ->and($project->deployments()->count())->toBe(0);
})->with(['pendingBuild', 'failedBuild']);

describe('production database', function (): void {
    usesTemporaryAppDatabases();

    beforeEach(function (): void {
        $this->tasks = ['name' => '001_tasks.sql', 'sql' => 'CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT, created_at TEXT, updated_at TEXT) STRICT;'];
    });

    function productionTables(Project $project): array
    {
        $db = app(AppDatabase::class)->connect($project, AppEnvironment::Production);

        return array_keys(app(AppSchema::class)->tables($db));
    }

    it('applies the version migrations to production before switching', function (): void {
        $project = Project::factory()->create();
        $version = Version::factory()->for($project)->create(['app_migrations' => [$this->tasks]]);

        app(PublishVersion::class)->handle($version, $project->owner);

        expect(productionTables($project))->toBe(['tasks'])
            ->and($project->refresh()->published_version_id)->toBe($version->id);
    });

    it('asks before applying migrations that remove data', function (): void {
        $project = Project::factory()->create();
        app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 1, 'app_migrations' => [$this->tasks]]), $project->owner);
        $dropping = Version::factory()->for($project)->create(['number' => 2, 'app_migrations' => [$this->tasks, ['name' => '002_drop.sql', 'sql' => 'DROP TABLE tasks;']]]);

        try {
            app(PublishVersion::class)->handle($dropping, $project->owner);
            $this->fail('Expected a confirmation request.');
        } catch (PublishNeedsConfirmation $exception) {
            expect($exception->statements)->toBe(['DROP TABLE tasks']);
        }

        expect(productionTables($project))->toBe(['tasks']);

        expect(fn () => app(PublishVersion::class)->handle($dropping, $project->owner, confirmedDrops: ['DROP TABLE other']))
            ->toThrow(PublishNeedsConfirmation::class);

        app(PublishVersion::class)->handle($dropping, $project->owner, confirmedDrops: ['DROP TABLE tasks']);

        expect(productionTables($project))->toBe([])
            ->and($project->refresh()->published_version_id)->toBe($dropping->id);
    });

    it('snapshots production before a confirmed drop, so the data removed can come back', function (): void {
        $project = Project::factory()->create();
        app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 1, 'app_migrations' => [$this->tasks]]), $project->owner);
        $added = Version::factory()->for($project)->create(['number' => 2, 'app_migrations' => [$this->tasks, ['name' => '002_notes.sql', 'sql' => 'CREATE TABLE notes (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT) STRICT;']]]);
        app(PublishVersion::class)->handle($added, $project->owner);
        expect(app(AppDatabaseSnapshotsQuery::class)->handle($project))->toBe([]);
        $dropping = Version::factory()->for($project)->create(['number' => 3, 'app_migrations' => [$this->tasks, ['name' => '002_notes.sql', 'sql' => 'CREATE TABLE notes (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT) STRICT;'], ['name' => '003_drop.sql', 'sql' => 'DROP TABLE tasks;']]]);

        app(PublishVersion::class)->handle($dropping, $project->owner, confirmedDrops: ['DROP TABLE tasks']);

        expect(app(AppDatabaseSnapshotsQuery::class)->handle($project))->toHaveCount(1);
    });

    it('keeps the current publication when a migration fails in production', function (): void {
        $project = Project::factory()->create();
        $live = Version::factory()->for($project)->create(['number' => 1]);
        app(PublishVersion::class)->handle($live, $project->owner);
        $broken = Version::factory()->for($project)->create(['number' => 2, 'app_migrations' => [['name' => '001_x.sql', 'sql' => 'ALTER TABLE nada ADD COLUMN x TEXT;']]]);

        expect(fn () => app(PublishVersion::class)->handle($broken, $project->owner))
            ->toThrow(ProductionMigrationFailed::class, '001_x.sql');
        expect($project->refresh()->published_version_id)->toBe($live->id);
    });
});
