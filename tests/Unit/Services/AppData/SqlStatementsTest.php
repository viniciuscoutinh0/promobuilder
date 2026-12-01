<?php

declare(strict_types=1);

use App\Enums\MigrationStatementKind;
use App\Exceptions\AppData\InvalidAppSql;
use App\Services\AppData\SqlStatements;

it('splits statements outside strings, identifiers and comments', function (): void {
    $sql = <<<'SQL'
        -- tabela de tarefas; com ponto e vírgula
        CREATE TABLE tasks (id INTEGER PRIMARY KEY, title TEXT DEFAULT 'a;b') STRICT;
        /* bloco; */ INSERT INTO tasks (title) VALUES ('it''s; fine');
        INSERT INTO "tasks" (title) VALUES ("x;y")
        SQL;

    expect(SqlStatements::split($sql))->toBe([
        "CREATE TABLE tasks (id INTEGER PRIMARY KEY, title TEXT DEFAULT 'a;b') STRICT",
        "INSERT INTO tasks (title) VALUES ('it''s; fine')",
        'INSERT INTO "tasks" (title) VALUES ("x;y")',
    ]);
});

it('keeps whitespace inside string literals', function (): void {
    expect(SqlStatements::split("INSERT INTO t (a) VALUES ('dois  espaços\n e linha')"))
        ->toBe(["INSERT INTO t (a) VALUES ('dois  espaços\n e linha')"]);
});

it('rejects an unterminated string or comment', function (string $sql): void {
    expect(fn () => SqlStatements::split($sql))->toThrow(InvalidAppSql::class);
})->with(["INSERT INTO t VALUES ('x)", 'SELECT 1 /* open']);

it('classifies the statements a migration may use', function (string $sql, MigrationStatementKind $kind, string $table): void {
    $statement = SqlStatements::classifyMigration($sql);

    expect($statement->kind)->toBe($kind)->and($statement->table)->toBe($table);
})->with([
    ['CREATE TABLE IF NOT EXISTS tasks (id INTEGER PRIMARY KEY) STRICT', MigrationStatementKind::CreateTable, 'tasks'],
    ['create table "clientes" (id integer primary key) strict', MigrationStatementKind::CreateTable, 'clientes'],
    ['ALTER TABLE tasks ADD COLUMN done INTEGER NOT NULL DEFAULT 0', MigrationStatementKind::AddColumn, 'tasks'],
    ['ALTER TABLE tasks ADD due TEXT', MigrationStatementKind::AddColumn, 'tasks'],
    ['ALTER TABLE tasks DROP COLUMN due', MigrationStatementKind::DropColumn, 'tasks'],
    ['DROP TABLE IF EXISTS tasks', MigrationStatementKind::DropTable, 'tasks'],
    ['CREATE UNIQUE INDEX tasks_title ON tasks (title)', MigrationStatementKind::CreateIndex, 'tasks'],
    ['DROP INDEX IF EXISTS tasks_title', MigrationStatementKind::DropIndex, 'tasks_title'],
    ["INSERT OR IGNORE INTO tasks (title) VALUES ('a')", MigrationStatementKind::Insert, 'tasks'],
    ["INSERT INTO tasks (title) VALUES ('select')", MigrationStatementKind::Insert, 'tasks'],
]);

it('refuses statements outside the allowlist', function (string $sql): void {
    expect(fn () => SqlStatements::classifyMigration($sql))->toThrow(InvalidAppSql::class);
})->with([
    'attach' => "ATTACH DATABASE '/etc/x' AS x",
    'pragma' => 'PRAGMA writable_schema = ON',
    'vacuum into' => "VACUUM INTO '/tmp/x'",
    'trigger' => 'CREATE TRIGGER t AFTER INSERT ON tasks BEGIN SELECT 1; END',
    'view' => 'CREATE VIEW v AS SELECT 1',
    'temp table' => 'CREATE TEMP TABLE t (id INTEGER)',
    'table from select' => 'CREATE TABLE t AS SELECT 1',
    'schema prefix' => 'CREATE TABLE main.t (id INTEGER PRIMARY KEY) STRICT',
    'reserved name' => 'CREATE TABLE _migrations (id INTEGER PRIMARY KEY) STRICT',
    'sqlite name' => 'CREATE TABLE sqlite_x (id INTEGER PRIMARY KEY) STRICT',
    'rename' => 'ALTER TABLE tasks RENAME TO x',
    'update' => 'UPDATE tasks SET title = 1',
    'delete' => 'DELETE FROM tasks',
    'insert or replace' => "INSERT OR REPLACE INTO tasks (id, title) VALUES (1, 'x')",
    'insert select' => 'INSERT INTO tasks (title) SELECT name FROM _migrations',
]);

it('accepts a single read query and lists its named parameters', function (): void {
    $sql = "WITH t AS (SELECT * FROM tasks WHERE owner_id = :current_user) SELECT * FROM t WHERE title <> ':fake' AND due > :since";

    expect(SqlStatements::readQuery($sql))->toBe($sql)
        ->and(SqlStatements::parameters($sql))->toBe(['current_user', 'since']);
});

it('refuses queries that are not a single read', function (string $sql): void {
    expect(fn () => SqlStatements::readQuery($sql))->toThrow(InvalidAppSql::class);
})->with([
    'write' => 'DELETE FROM tasks',
    'two statements' => 'SELECT 1; SELECT 2',
    'pragma' => 'PRAGMA table_info(tasks)',
    'empty' => '-- nada',
]);
