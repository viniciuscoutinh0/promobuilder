<?php

declare(strict_types=1);

use App\Data\AppData\AppMigrationData;
use App\Data\AppData\AppRowFilterData;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Queries\AppData\BrowseAppTableQuery;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->databasesPath);
    $this->project = Project::factory()->create();
    $db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview);
    app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile('001_tasks.sql', <<<'SQL'
        CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT, done INTEGER, created_at TEXT, updated_at TEXT) STRICT;
        INSERT INTO tasks (owner_id, title, done) VALUES (1, 'A', 0), (2, 'B', 1), (3, 'C', 1), (1, 'D', 0);
        SQL)]);
});

afterEach(function (): void {
    File::deleteDirectory($this->databasesPath);
});

it('pages through every user\'s rows with the total', function (): void {
    $page = app(BrowseAppTableQuery::class)->handle($this->project, AppEnvironment::Preview, 'tasks',
        new AppRowFilterData(where: ['done' => 1], orderBy: 'title', direction: 'desc', perPage: 1));

    expect($page['total'])->toBe(2)
        ->and(array_column($page['rows'], 'title'))->toBe(['C']);
});

it('streams all filtered rows for export', function (): void {
    $rows = iterator_to_array(app(BrowseAppTableQuery::class)->cursor($this->project, AppEnvironment::Preview, 'tasks',
        new AppRowFilterData(where: ['owner_id' => 1])), false);

    expect(array_column($rows, 'title'))->toBe(['A', 'D']);
});

it('lists the tables and finds nothing when the environment has no database', function (): void {
    $query = app(BrowseAppTableQuery::class);

    expect(array_keys($query->tables($this->project, AppEnvironment::Preview)))->toBe(['tasks'])
        ->and($query->tables($this->project, AppEnvironment::Production))->toBe([])
        ->and(app(AppDatabase::class)->exists($this->project, AppEnvironment::Production))->toBeFalse();
});

it('refuses filters on columns the table does not have', function (): void {
    expect(fn () => app(BrowseAppTableQuery::class)->handle($this->project, AppEnvironment::Preview, 'tasks', new AppRowFilterData(where: ['nada' => 1])))
        ->toThrow(InvalidArgumentException::class);
});
