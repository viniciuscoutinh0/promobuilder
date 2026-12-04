<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Enums\BuildStatus;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use App\Services\AppData\AppSchema;
use App\Services\AppData\AppSchemaRules;

/**
 * Empties the preview database and rebuilds it from the migrations (and seed rows) of the newest
 * successful build. Tables are dropped inside the database instead of deleting the file, so open
 * connections of the gateway never write into an orphaned file.
 */
final readonly class ResetPreviewDatabase
{
    public function __construct(
        private AppDatabase $databases,
        private AppSchema $schema,
        private AppMigrator $migrator,
    ) {}

    public function handle(Project $project): void
    {
        if (! $this->databases->exists($project, AppEnvironment::Preview)) {
            return;
        }

        /** @var list<array{name: string, sql: string}> $stored */
        $stored = $project->versions()
            ->where('build_status', BuildStatus::Succeeded->value)
            ->orderByDesc('number')
            ->first(['app_migrations'])
            ?->app_migrations ?? [];

        $db = $this->databases->connect($project, AppEnvironment::Preview);
        // Foreign keys between app tables would block dropping them one by one (cannot change inside a transaction).
        $db->exec('PRAGMA foreign_keys = OFF');

        try {
            // Drops and migrations in one transaction: a failure leaves the old data, never an empty database.
            $this->migrator->migrate($db, AppMigrationData::fromFiles(array_column($stored, 'sql', 'name')), beforeApply: function (\PDO $db): void {
                foreach (array_keys($this->schema->tables($db)) as $table) {
                    $db->exec('DROP TABLE '.AppSchemaRules::quote($table));
                }

                $db->exec('DELETE FROM '.AppSchemaRules::MIGRATIONS_TABLE);
            });
        } finally {
            $db->exec('PRAGMA foreign_keys = ON');
        }

        // Only gives the space back; a busy database just keeps its size until the next reset.
        rescue(fn () => $db->exec('VACUUM'), report: false);
    }
}
