<?php

declare(strict_types=1);

use App\Data\AppData\AppMigrationData;
use App\Exceptions\AppData\InvalidAppSql;

it('validates migration file names and contents before touching the database', function (): void {
    expect(fn () => AppMigrationData::fromFile('tasks.sql', 'CREATE TABLE tasks (id INTEGER PRIMARY KEY) STRICT;'))->toThrow(InvalidAppSql::class, 'tasks.sql')
        ->and(fn () => AppMigrationData::fromFile('001_x.sql', "ATTACH DATABASE 'x' AS y;"))->toThrow(InvalidAppSql::class);
});
