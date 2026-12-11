<?php

declare(strict_types=1);

use App\Actions\AppData\SnapshotAppDatabase;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Queries\AppData\AppDatabaseSnapshotsQuery;
use App\Services\AppData\AppDatabase;

usesTemporaryAppDatabases();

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

it('keeps the old snapshots of a database whose snapshot failed today', function (): void {
    $project = Project::factory()->create();
    app(AppDatabase::class)->connect($project, AppEnvironment::Production)->exec('CREATE TABLE lojas (id INTEGER PRIMARY KEY)');
    $this->travelTo('2026-11-01 02:30:00');
    app(SnapshotAppDatabase::class)->handle($project);
    $this->travelTo('2026-11-14 02:30:00');
    $this->mock(SnapshotAppDatabase::class)->shouldReceive('handle')->andThrow(new RuntimeException('disk full'));

    $this->artisan('promobuilder:snapshot-app-databases')->expectsOutputToContain('Took 0 snapshots.')->assertSuccessful();

    expect(array_column(app(AppDatabaseSnapshotsQuery::class)->handle($project), 'name'))->toBe(['2026-11-01_023000.sqlite']);
});
