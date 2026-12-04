<?php

declare(strict_types=1);

use App\Data\AppData\AppMigrationData;
use App\Data\AppData\CompiledQueryData;
use App\Enums\AppEnvironment;
use App\Exceptions\AppData\InvalidAppSql;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use App\Services\AppData\AppQueryCompiler;
use App\Services\AppData\AppSchema;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->databasesPath);
    $this->project = Project::factory()->create();
    $this->db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview);
});

afterEach(function (): void {
    File::deleteDirectory($this->databasesPath);
});

const TASKS = <<<'SQL'
    CREATE TABLE tasks (
        id INTEGER PRIMARY KEY,
        owner_id INTEGER,
        title TEXT NOT NULL,
        done INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    ) STRICT;
    CREATE INDEX tasks_done ON tasks (done);
    SQL;

it('keeps one file per project and environment', function (): void {
    $databases = app(AppDatabase::class);

    expect($databases->path($this->project, AppEnvironment::Preview))
        ->toBe("{$this->databasesPath}/{$this->project->public_id}/preview.sqlite")
        ->and(File::exists($databases->path($this->project, AppEnvironment::Preview)))->toBeTrue()
        ->and($databases->exists($this->project, AppEnvironment::Production))->toBeFalse();
});

it('applies pending migrations once and records them', function (): void {
    $migrations = [AppMigrationData::fromFile('001_tasks.sql', TASKS)];

    expect(app(AppMigrator::class)->migrate($this->db, $migrations))->toBe(['001_tasks.sql'])
        ->and(app(AppMigrator::class)->migrate($this->db, $migrations))->toBe([]);

    $schema = app(AppSchema::class)->tables($this->db);
    expect(array_keys($schema))->toBe(['tasks'])
        ->and($schema['tasks']->columnNames())->toBe(['id', 'owner_id', 'title', 'done', 'created_at', 'updated_at'])
        ->and($schema['tasks']->indexes[0]['name'])->toBe('tasks_done');
});

it('refuses a migration edited after it was applied', function (): void {
    app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_tasks.sql', TASKS)]);

    expect(fn () => app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_tasks.sql', TASKS.' INSERT INTO tasks (title, created_at, updated_at) VALUES (1, 2, 3);')]))
        ->toThrow(InvalidAppSql::class, 'changed after it was applied');
});

it('accepts applied migrations missing from the code, as after restoring a version', function (): void {
    app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_tasks.sql', TASKS)]);

    expect(app(AppMigrator::class)->migrate($this->db, []))->toBe([]);
});

it('rolls back every pending migration when one fails', function (): void {
    $migrations = [
        AppMigrationData::fromFile('001_tasks.sql', TASKS),
        AppMigrationData::fromFile('002_broken.sql', 'ALTER TABLE missing ADD COLUMN x TEXT;'),
    ];

    expect(fn () => app(AppMigrator::class)->migrate($this->db, $migrations))
        ->toThrow(InvalidAppSql::class, '002_broken.sql');
    expect(app(AppSchema::class)->tables($this->db))->toBe([]);
});

it('requires strict tables with the platform columns and no blobs', function (string $sql, string $problem): void {
    expect(fn () => app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_bad.sql', $sql)]))
        ->toThrow(InvalidAppSql::class, $problem);
})->with([
    'not strict' => ['CREATE TABLE t (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT);', 'STRICT'],
    'no owner' => ['CREATE TABLE t (id INTEGER PRIMARY KEY, created_at TEXT, updated_at TEXT) STRICT;', 'owner_id'],
    'text id' => ['CREATE TABLE t (id TEXT PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT) STRICT;', 'id INTEGER PRIMARY KEY'],
    'blob' => ['CREATE TABLE t (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT, f BLOB) STRICT;', 'BLOB'],
    'bad column name' => ['CREATE TABLE t (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT, "Nome" TEXT) STRICT;', 'Nome'],
]);

it('validates migration file names and contents before touching the database', function (): void {
    expect(fn () => AppMigrationData::fromFile('tasks.sql', TASKS))->toThrow(InvalidAppSql::class, 'tasks.sql')
        ->and(fn () => AppMigrationData::fromFile('001_x.sql', "ATTACH DATABASE 'x' AS y;"))->toThrow(InvalidAppSql::class);
});

it('lists the destructive statements still pending', function (): void {
    app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_tasks.sql', TASKS)]);
    $migrations = [
        AppMigrationData::fromFile('001_tasks.sql', TASKS),
        AppMigrationData::fromFile('002_drop.sql', 'ALTER TABLE tasks DROP COLUMN done; DROP INDEX tasks_done;'),
    ];

    expect(app(AppMigrator::class)->pendingDestructive($this->db, $migrations))->toBe(['ALTER TABLE tasks DROP COLUMN done']);
});

it('caps the file size of the environment', function (): void {
    config()->set('promobuilder.app_databases.max_megabytes.preview', 1);
    $db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview);

    expect((int) $db->query('PRAGMA max_page_count')->fetchColumn() * (int) $db->query('PRAGMA page_size')->fetchColumn())
        ->toBeLessThanOrEqual(1024 * 1024);
});

it('compiles project queries and lists their parameters', function (): void {
    app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_tasks.sql', TASKS)]);

    $queries = app(AppQueryCompiler::class)->compile($this->db, [
        'abertas.sql' => 'SELECT title FROM tasks WHERE done = :done',
    ]);

    expect($queries)->toEqual(['abertas' => new CompiledQueryData('SELECT title FROM tasks WHERE done = :done', ['done'])]);
});

it('rejects queries that do not run against the schema or that write', function (array $files): void {
    app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_tasks.sql', TASKS)]);

    expect(fn () => app(AppQueryCompiler::class)->compile($this->db, $files))->toThrow(InvalidAppSql::class);
})->with([
    'unknown table' => [['x.sql' => 'SELECT * FROM nada']],
    'write' => [['x.sql' => 'DELETE FROM tasks']],
    'bad name' => [['Relatório.sql' => 'SELECT 1']],
    'platform table' => [['x.sql' => 'SELECT * FROM _migrations']],
    'schema prefix' => [['x.sql' => 'SELECT * FROM main.tasks']],
    'quoted schema prefix' => [['x.sql' => 'SELECT * FROM "main"."tasks"']],
    'temp prefix' => [['x.sql' => 'SELECT * FROM temp.tasks']],
    'sqlite schema' => [['x.sql' => 'SELECT sql FROM sqlite_schema']],
    'mixed case parameter' => [['x.sql' => 'SELECT * FROM tasks WHERE done = :Done']],
]);
