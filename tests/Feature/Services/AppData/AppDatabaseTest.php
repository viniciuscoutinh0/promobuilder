<?php

declare(strict_types=1);

use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->databasesPath);
    $this->project = Project::factory()->create();
});

afterEach(function (): void {
    File::deleteDirectory($this->databasesPath);
});

it('keeps one database per project and environment', function (): void {
    $databases = app(AppDatabase::class);

    $databases->connect($this->project, AppEnvironment::Preview);

    expect($databases->exists($this->project, AppEnvironment::Preview))->toBeTrue()
        ->and($databases->exists($this->project, AppEnvironment::Production))->toBeFalse()
        ->and($databases->exists(Project::factory()->create(), AppEnvironment::Preview))->toBeFalse();
});

it('reads without ever creating a database', function (): void {
    $databases = app(AppDatabase::class);

    expect($databases->connectReadOnly($this->project, AppEnvironment::Production))->toBeNull()
        ->and($databases->exists($this->project, AppEnvironment::Production))->toBeFalse();
});

it('cannot write through a read-only connection', function (): void {
    $databases = app(AppDatabase::class);
    $databases->connect($this->project, AppEnvironment::Preview)->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY)');

    expect(fn () => $databases->connectReadOnly($this->project, AppEnvironment::Preview)->exec('INSERT INTO notes DEFAULT VALUES'))
        ->toThrow(PDOException::class, 'readonly');
});

it('caps the file size of the environment', function (): void {
    config()->set('promobuilder.app_databases.max_megabytes.preview', 1);
    $db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview);

    expect((int) $db->query('PRAGMA max_page_count')->fetchColumn() * (int) $db->query('PRAGMA page_size')->fetchColumn())
        ->toBeLessThanOrEqual(1024 * 1024);
});
