<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Data\AppData\AppMigrationData;
use App\Data\AppData\PreparedAppDataData;
use App\Data\Apps\AppManifestData;
use App\Enums\AppEnvironment;
use App\Exceptions\AppData\InvalidAppSql;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use App\Services\AppData\AppQueryCompiler;
use App\Services\AppData\AppSchema;

/**
 * After a successful build: applies the commit's migrations to the preview database and checks the
 * manifest and the project queries against the resulting schema. Any problem fails the build.
 */
final readonly class PreparePreviewDatabase
{
    public function __construct(
        private AppDatabase $databases,
        private AppMigrator $migrator,
        private AppSchema $schema,
        private AppQueryCompiler $compiler,
    ) {}

    /**
     * @param  array<string, string>  $migrationFiles  db/migrations: name => SQL
     * @param  array<string, string>  $queryFiles  db/queries: name => SQL
     *
     * @throws InvalidAppSql
     */
    public function handle(Project $project, AppManifestData $manifest, array $migrationFiles, array $queryFiles): PreparedAppDataData
    {
        $migrations = AppMigrationData::fromFiles($migrationFiles);

        // Apps without data never get a database file.
        if ($migrations === [] && $queryFiles === [] && $manifest->tableNames() === []) {
            return new PreparedAppDataData($manifest, []);
        }

        $db = $this->databases->connect($project, AppEnvironment::Preview);
        $queries = [];

        // Checked before the migrations commit: a failed build leaves the preview schema as it was,
        // so the agent can still fix the new migration file instead of stacking another one.
        $this->migrator->migrate($db, $migrations, function (\PDO $db) use ($manifest, $queryFiles, &$queries): void {
            $missing = array_diff($manifest->tableNames(), array_keys($this->schema->tables($db)));

            if ($missing !== []) {
                throw InvalidAppSql::because('Declared in '.AppManifestData::FILE.' but created by no migration: '.implode(', ', $missing).'.');
            }

            $queries = $this->compiler->compile($db, $queryFiles);
        });

        return new PreparedAppDataData(
            $manifest->withQueries($queries),
            array_map(fn (AppMigrationData $migration): array => $migration->toArray(), $migrations),
        );
    }
}
