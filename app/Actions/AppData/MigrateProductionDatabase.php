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

/**
 * Applies a version's pending migrations to the production database, as part of publishing it.
 */
final readonly class MigrateProductionDatabase
{
    public function __construct(
        private AppDatabase $databases,
        private AppMigrator $migrator,
    ) {}

    /**
     * @param  list<string>  $confirmedDrops  Destructive statements the publisher saw and confirmed.
     *
     * @throws PublishNeedsConfirmation when pending migrations remove data the publisher did not confirm.
     * @throws ProductionMigrationFailed when a migration fails; production keeps its schema.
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
            $db = $this->databases->connect($version->project()->firstOrFail(), AppEnvironment::Production);

            $destructive = $this->migrator->pendingDestructive($db, $migrations);

            // The confirmation covers exactly what was shown: anything else asks again.
            if ($destructive !== [] && $destructive !== $confirmedDrops) {
                throw new PublishNeedsConfirmation($destructive);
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
