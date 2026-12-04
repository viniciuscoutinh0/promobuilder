<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Enums\BuildStatus;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;

/**
 * Empties the preview database and rebuilds it from the migrations (and seed rows) of the newest
 * successful build. Tables are dropped inside the database instead of deleting the file, so open
 * connections of the gateway never write into an orphaned file.
 */
final readonly class ResetPreviewDatabase
{
    public function __construct(
        private AppDatabase $databases,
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

        $migrations = AppMigrationData::fromFiles(array_column($stored, 'sql', 'name'));
        $db = $this->databases->connect($project, AppEnvironment::Preview);

        $this->databases->withoutForeignKeys($db, fn (): array => $this->migrator->rebuild($db, $migrations));
        $this->databases->compact($db);
    }
}
