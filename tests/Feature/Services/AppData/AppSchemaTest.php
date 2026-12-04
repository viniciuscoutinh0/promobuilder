<?php

declare(strict_types=1);

use App\Exceptions\AppData\InvalidAppSql;
use App\Services\AppData\AppSchema;

it('lists the app tables with their columns and indexes', function (): void {
    $db = new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0, '
        .'created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT; CREATE INDEX tasks_done ON tasks (done);');

    $schema = app(AppSchema::class)->tables($db);

    expect(array_keys($schema))->toBe(['tasks'])
        ->and($schema['tasks']->columnNames())->toBe(['id', 'owner_id', 'title', 'done', 'created_at', 'updated_at'])
        ->and($schema['tasks']->indexes[0]['name'])->toBe('tasks_done');
});

it('requires strict tables with the platform columns and no blobs', function (string $sql, string $problem): void {
    $db = new PDO('sqlite::memory:');
    $db->exec($sql);

    expect(fn () => app(AppSchema::class)->validate($db))->toThrow(InvalidAppSql::class, $problem);
})->with([
    'not strict' => ['CREATE TABLE t (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT);', 'STRICT'],
    'no owner' => ['CREATE TABLE t (id INTEGER PRIMARY KEY, created_at TEXT, updated_at TEXT) STRICT;', 'owner_id'],
    'text id' => ['CREATE TABLE t (id TEXT PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT) STRICT;', 'id INTEGER PRIMARY KEY'],
    'blob' => ['CREATE TABLE t (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT, f BLOB) STRICT;', 'BLOB'],
    'bad column name' => ['CREATE TABLE t (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT, "Nome" TEXT) STRICT;', 'Nome'],
]);
