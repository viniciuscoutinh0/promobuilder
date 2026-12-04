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
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('snapshots every production database and drops snapshots past the retention', function (): void {
    $project = Project::factory()->create();
    $withoutData = Project::factory()->create();
    app(AppDatabase::class)->connect($project, AppEnvironment::Production)->exec('CREATE TABLE lojas (id INTEGER PRIMARY KEY)');
    $this->travelTo('2026-11-01 02:30:00');
    app(SnapshotAppDatabase::class)->handle($project);
    $this->travelTo('2026-11-14 02:30:00');

    $this->artisan('promobuilder:snapshot-app-databases')->expectsOutputToContain('Took 1 snapshots.')->assertSuccessful();

    expect(array_column(app(AppDatabaseSnapshotsQuery::class)->handle($project), 'name'))->toBe(['2026-11-14_023000.sqlite'])
        ->and(app(AppDatabaseSnapshotsQuery::class)->handle($withoutData))->toBe([]);
});
