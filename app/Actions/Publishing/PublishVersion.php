<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Actions\AppData\MigrateProductionDatabase;
use App\Actions\Projects\LockProject;
use App\Actions\Routines\SyncRoutineSchedules;
use App\Enums\BuildStatus;
use App\Exceptions\Publishing\BuildNotPublishable;
use App\Exceptions\Publishing\ProductionMigrationFailed;
use App\Exceptions\Publishing\PublishNeedsConfirmation;
use App\Models\Deployment;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\DB;

/**
 * Points the published app at the build of one version, after applying its migrations to the
 * production database. Later edits do not reach production.
 */
final readonly class PublishVersion
{
    public function __construct(
        private LockProject $lockProject,
        private MigrateProductionDatabase $migrateDatabase,
        private SyncRoutineSchedules $syncRoutines,
    ) {}

    /**
     * @param  list<string>  $confirmedDrops  Statements removing tables or columns that the publisher confirmed.
     *
     * @throws BuildNotPublishable
     * @throws PublishNeedsConfirmation
     * @throws ProductionMigrationFailed when the production database refuses the version's migrations.
     */
    public function handle(Version $version, User $publisher, array $confirmedDrops = []): Deployment
    {
        if ($version->build_status !== BuildStatus::Succeeded) {
            throw BuildNotPublishable::for($version);
        }

        return DB::transaction(function () use ($version, $publisher, $confirmedDrops): Deployment {
            $project = $this->lockProject->handle($version->project()->firstOrFail());

            // Schema first: if it fails, production keeps serving the current version on the old schema.
            // Migrations are additive by rule, so the old code also runs on the new schema if the switch
            // below fails after they committed.
            $this->migrateDatabase->handle($version, $confirmedDrops);

            $project->update(['published_version_id' => $version->id]);
            $this->syncRoutines->handle($project);

            return $project->deployments()->create([
                'version_id' => $version->id,
                'published_by' => $publisher->id,
            ]);
        });
    }
}
