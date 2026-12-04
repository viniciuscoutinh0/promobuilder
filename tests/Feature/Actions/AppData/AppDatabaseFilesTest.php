<?php

declare(strict_types=1);

use App\Actions\AppData\ResetPreviewDatabase;
use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Exceptions\AppData\InvalidAppSql;
use App\Models\Project;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->databasesPath);
    $this->project = Project::factory()->create();
    $this->migration = ['name' => '001_tasks.sql', 'sql' => "CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT, created_at TEXT, updated_at TEXT) STRICT;\nINSERT INTO tasks (title) VALUES ('semente');"];
    Version::factory()->for($this->project)->create(['number' => 1, 'app_migrations' => [$this->migration]]);
    $this->db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview);
    app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile($this->migration['name'], $this->migration['sql'])]);
    $this->db->exec("INSERT INTO tasks (title) VALUES ('teste do editor')");
});

afterEach(function (): void {
    File::deleteDirectory($this->databasesPath);
});

it('resets the preview data to the migrations and seed rows of the current build', function (): void {
    app(ResetPreviewDatabase::class)->handle($this->project);

    $db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview);
    expect($db->query('SELECT title FROM tasks')->fetchAll(PDO::FETCH_COLUMN))->toBe(['semente'])
        ->and($db->query('SELECT name FROM _migrations')->fetchAll(PDO::FETCH_COLUMN))->toBe(['001_tasks.sql']);
});

it('ignores a newer version whose build failed', function (): void {
    Version::factory()->for($this->project)->failedBuild()->create(['number' => 2, 'app_migrations' => [['name' => '001_tasks.sql', 'sql' => 'ALTER TABLE nada ADD COLUMN x TEXT;']]]);

    app(ResetPreviewDatabase::class)->handle($this->project);

    expect(app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview)->query('SELECT title FROM tasks')->fetchAll(PDO::FETCH_COLUMN))->toBe(['semente']);
});

it('keeps the old data when the reset cannot rebuild the schema', function (): void {
    Version::query()->update(['app_migrations' => [['name' => '001_tasks.sql', 'sql' => 'ALTER TABLE nada ADD COLUMN x TEXT;']]]);

    expect(fn () => app(ResetPreviewDatabase::class)->handle($this->project))->toThrow(InvalidAppSql::class);

    expect(app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview)->query('SELECT count(*) FROM tasks')->fetchColumn())->toBe(2);
});

it('copies a consistent snapshot of the database file', function (): void {
    $target = $this->databasesPath.'/copia.sqlite';

    app(AppDatabase::class)->copyTo($this->project, AppEnvironment::Preview, $target);

    $copy = new PDO('sqlite:'.$target);
    expect($copy->query('SELECT count(*) FROM tasks')->fetchColumn())->toBe(2);
});
