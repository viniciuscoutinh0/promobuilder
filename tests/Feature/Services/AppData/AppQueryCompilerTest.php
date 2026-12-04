<?php

declare(strict_types=1);

use App\Data\AppData\CompiledQueryData;
use App\Exceptions\AppData\InvalidAppSql;
use App\Services\AppData\AppQueryCompiler;

beforeEach(function (): void {
    $this->db = new PDO('sqlite::memory:');
    $this->db->exec('CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0, '
        .'created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT; CREATE TABLE _migrations (name TEXT PRIMARY KEY) STRICT;');
});

it('compiles project queries and lists their parameters', function (): void {
    $queries = app(AppQueryCompiler::class)->compile($this->db, ['abertas.sql' => 'SELECT title FROM tasks WHERE done = :done']);

    expect($queries)->toEqual(['abertas' => new CompiledQueryData('SELECT title FROM tasks WHERE done = :done', ['done'])]);
});

it('rejects queries that do not run against the schema or that write', function (array $files): void {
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
