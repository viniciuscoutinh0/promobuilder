<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Data\AppData\AppMigrationData;
use App\Data\AppData\AppTableSchemaData;
use App\Data\AppData\PreparedAppDataData;
use App\Data\Apps\AppManifestData;
use App\Data\Apps\AppTableManagerData;
use App\Enums\AppEnvironment;
use App\Exceptions\AppData\InvalidAppSql;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use App\Services\AppData\AppQueryCompiler;
use App\Services\AppData\AppSchema;
use App\Services\AppData\AppSchemaRules;
use App\Services\Builder\BuilderContract;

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
                throw InvalidAppSql::because('Declared in '.BuilderContract::appConfigFile().' but created by no migration: '.implode(', ', $missing).'.');
            }

            $this->checkManagedTables($manifest, $this->schema->tables($db));

            $queries = $this->compiler->compile($db, $queryFiles);
        });

        return new PreparedAppDataData(
            $manifest->withQueries($queries),
            array_map(fn (AppMigrationData $migration): array => $migration->toArray(), $migrations),
        );
    }

    /**
     * A managed table keeps who changed each row, and its manager columns must exist (ADR 0013).
     *
     * @param  array<string, AppTableSchemaData>  $schema
     */
    private function checkManagedTables(AppManifestData $manifest, array $schema): void
    {
        foreach ($manifest->managedTables() as $name => $rules) {
            $columns = array_column($schema[$name]->columns, 'type', 'name');

            if (($columns[AppSchemaRules::UPDATED_BY] ?? null) !== 'INTEGER') {
                throw InvalidAppSql::because("Table \"{$name}\" is managed by a role, so it needs the column \"".AppSchemaRules::UPDATED_BY.' INTEGER" (the platform fills it with who changed the row).');
            }

            $missing = array_diff($rules->managerColumns, array_keys($columns));

            if ($missing !== []) {
                throw InvalidAppSql::because("Table \"{$name}\" lists in \"managerColumns\" columns it does not have: ".implode(', ', $missing).'.');
            }

            $matched = array_merge(...array_map(fn (AppTableManagerData $manager): array => array_keys($manager->match), $rules->managedBy));
            $missing = array_values(array_unique(array_diff($matched, array_keys($columns))));

            if ($missing !== []) {
                throw InvalidAppSql::because("Table \"{$name}\" matches in \"managedBy\" columns it does not have: ".implode(', ', $missing).'.');
            }
        }
    }
}
