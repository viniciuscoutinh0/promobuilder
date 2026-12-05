<?php

declare(strict_types=1);

use App\Data\AppData\AppMigrationData;
use App\Exceptions\AppData\InvalidAppSql;
use App\Services\AppData\AppMigrator;
use App\Services\AppData\AppSchema;

beforeEach(function (): void {
    $this->db = new PDO('sqlite::memory:');
    $this->tasks = AppMigrationData::fromFile('001_tasks.sql', <<<'SQL'
        CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;
        CREATE INDEX tasks_done ON tasks (done);
        SQL);
});

it('applies pending migrations once and records them', function (): void {
    expect(app(AppMigrator::class)->migrate($this->db, [$this->tasks]))->toBe(['001_tasks.sql'])
        ->and(app(AppMigrator::class)->migrate($this->db, [$this->tasks]))->toBe([])
        ->and(array_keys(app(AppSchema::class)->tables($this->db)))->toBe(['tasks']);
});

it('refuses a migration edited after it was applied', function (): void {
    app(AppMigrator::class)->migrate($this->db, [$this->tasks]);
    $edited = AppMigrationData::fromFile('001_tasks.sql', $this->tasks->sql.' INSERT INTO tasks (title, created_at, updated_at) VALUES (1, 2, 3);');

    expect(fn () => app(AppMigrator::class)->migrate($this->db, [$edited]))
        ->toThrow(InvalidAppSql::class, 'changed after it was applied');
});

it('accepts applied migrations missing from the code, as after restoring a version', function (): void {
    app(AppMigrator::class)->migrate($this->db, [$this->tasks]);

    expect(app(AppMigrator::class)->migrate($this->db, []))->toBe([]);
});

it('rolls back every pending migration when one fails', function (): void {
    $migrations = [$this->tasks, AppMigrationData::fromFile('002_broken.sql', 'ALTER TABLE missing ADD COLUMN x TEXT;')];

    expect(fn () => app(AppMigrator::class)->migrate($this->db, $migrations))
        ->toThrow(InvalidAppSql::class, '002_broken.sql');
    expect(app(AppSchema::class)->tables($this->db))->toBe([]);
});

it('refuses migrations that leave a table against the platform rules', function (): void {
    expect(fn () => app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_bad.sql', 'CREATE TABLE t (id INTEGER PRIMARY KEY, created_at TEXT, updated_at TEXT) STRICT;')]))
        ->toThrow(InvalidAppSql::class, 'owner_id');
    expect(app(AppSchema::class)->tables($this->db))->toBe([]);
});

it('lists the destructive statements still pending', function (): void {
    app(AppMigrator::class)->migrate($this->db, [$this->tasks]);
    $migrations = [$this->tasks, AppMigrationData::fromFile('002_drop.sql', 'ALTER TABLE tasks DROP COLUMN done; DROP INDEX tasks_done;')];

    expect(app(AppMigrator::class)->pendingDestructive($this->db, $migrations))->toBe(['ALTER TABLE tasks DROP COLUMN done']);
});
