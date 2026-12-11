<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Exceptions\AppData\InvalidAppSql;
use App\Exceptions\Publishing\ProductionMigrationFailed;
use App\Exceptions\Publishing\PublishNeedsConfirmation;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;

final readonly class MigrateProductionDatabase
{
    public function __construct(
        private AppDatabase $databases,
        private AppMigrator $migrator,
        private SnapshotAppDatabase $snapshot,
    ) {}

    /**
     * @param  list<string>  $confirmedDrops
     *
     * @throws PublishNeedsConfirmation
     * @throws ProductionMigrationFailed
     */
    public function handle(Version $version, array $confirmedDrops): void
    {
        /** @var list<array{name: string, sql: string}> $stored */
        $stored = $version->app_migrations ?? [];

        if ($stored === []) {
            return;
        }

        try {
            $migrations = AppMigrationData::fromStored($stored);
            $project = $version->project()->firstOrFail();
            $db = $this->databases->connect($project, AppEnvironment::Production);

            $destructive = $this->migrator->pendingDestructive($db, $migrations);

            // The confirmation covers exactly what was shown: anything else asks again.
            if ($destructive !== [] && $destructive !== $confirmedDrops) {
                throw new PublishNeedsConfirmation($destructive);
            }

            // What a confirmed drop removes stays in a snapshot the owner can restore.
            if ($destructive !== []) {
                $this->snapshot->handle($project);
            }

            $this->migrator->migrate($db, $migrations);
        } catch (InvalidAppSql $exception) {
            throw ProductionMigrationFailed::because($exception->getMessage());
        } catch (\PDOException $exception) {
            report($exception);

            throw ProductionMigrationFailed::because('the production database is busy or unavailable. Try again.');
        }
    }
}
