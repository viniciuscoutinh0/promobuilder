<?php

declare(strict_types=1);

use App\Actions\AppData\SnapshotAppDatabase;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Queries\AppData\AppDatabaseSnapshotsQuery;
use App\Services\AppData\AppDatabase;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->root.'/databases');
    config()->set('promobuilder.app_databases.backups_path', $this->root.'/backups');
    $this->project = Project::factory()->create();
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('takes a snapshot of the production database and lists it', function (): void {
    app(AppDatabase::class)->connect($this->project, AppEnvironment::Production)->exec('CREATE TABLE lojas (id INTEGER PRIMARY KEY)');
    $this->travelTo('2026-11-14 02:30:00');

    $name = app(SnapshotAppDatabase::class)->handle($this->project);

    $snapshots = app(AppDatabaseSnapshotsQuery::class)->handle($this->project);
    expect($name)->toBe('2026-11-14_023000.sqlite')
        ->and($snapshots)->toHaveCount(1)
        ->and($snapshots[0]['name'])->toBe($name)
        ->and($snapshots[0]['size'])->toBeGreaterThan(0);
});

it('takes nothing from a project without a production database', function (): void {
    expect(app(SnapshotAppDatabase::class)->handle($this->project))->toBeNull()
        ->and(app(AppDatabaseSnapshotsQuery::class)->handle($this->project))->toBe([])
        ->and(app(AppDatabase::class)->exists($this->project, AppEnvironment::Production))->toBeFalse();
});
