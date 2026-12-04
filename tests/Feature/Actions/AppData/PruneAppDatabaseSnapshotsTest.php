<?php

declare(strict_types=1);

use App\Actions\AppData\PruneAppDatabaseSnapshots;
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
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('drops the snapshots taken before the retention', function (): void {
    config()->set('promobuilder.app_databases.backup_days', 7);
    $project = Project::factory()->create();
    app(AppDatabase::class)->connect($project, AppEnvironment::Production)->exec('CREATE TABLE lojas (id INTEGER PRIMARY KEY)');
    $this->travelTo('2026-11-01 02:30:00');
    app(SnapshotAppDatabase::class)->handle($project);
    $this->travelTo('2026-11-08 02:30:00');
    app(SnapshotAppDatabase::class)->handle($project);
    $this->travelTo('2026-11-14 02:30:00');

    expect(app(PruneAppDatabaseSnapshots::class)->handle($project))->toBe(1)
        ->and(array_column(app(AppDatabaseSnapshotsQuery::class)->handle($project), 'name'))->toBe(['2026-11-08_023000.sqlite']);
});
