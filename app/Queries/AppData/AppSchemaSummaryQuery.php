<?php

declare(strict_types=1);

namespace App\Queries\AppData;

use App\Data\Apps\AppManifestData;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppSchema;

/**
 * What the agent sees of the app database: never row data. The preview's, as last built, for the
 * app being edited; the production's, as published, for the app a deck reads (ADR 0025).
 */
final readonly class AppSchemaSummaryQuery
{
    public function __construct(
        private AppDatabase $databases,
        private AppSchema $schema,
    ) {}

    /**
     * @return array{tables: list<array{name: string, access: ?string, rows: int, columns: list<string>, indexes: list<string>}>, queries: array<string, list<string>>, sql: array<string, string>}
     */
    public function handle(Project $project, AppEnvironment $environment = AppEnvironment::Preview): array
    {
        $version = $environment === AppEnvironment::Production ? $project->publishedVersion() : $project->latestBuiltVersion();
        /** @var array<string, mixed>|null $config */
        $config = $version->first(['versions.app_config'])?->app_config;
        $manifest = AppManifestData::fromArray($config);
        $queries = $manifest->queryParameters();
        $sql = array_map(fn (string $name): string => (string) $manifest->query($name)?->sql, array_combine(array_keys($queries), array_keys($queries)));

        $db = $this->databases->connectReadOnly($project, $environment);

        if ($db === null) {
            return ['tables' => [], 'queries' => $queries, 'sql' => $sql];
        }

        // The app a deck reads never shows its counts (ADR 0025): no full scan of production on every turn.
        $counts = $environment === AppEnvironment::Preview ? $this->schema->rowCounts($db) : [];
        $tables = [];

        foreach ($this->schema->tables($db) as $table) {
            $tables[] = [
                'name' => $table->name,
                'access' => $manifest->table($table->name)?->access->value,
                'rows' => $counts[$table->name] ?? 0,
                'columns' => array_map(fn (array $column): string => trim("{$column['name']} {$column['type']}"
                    .($column['primaryKey'] ? ' PRIMARY KEY' : '').($column['notNull'] ? ' NOT NULL' : '')
                    .($column['default'] !== null ? " DEFAULT {$column['default']}" : '')), $table->columns),
                'indexes' => array_map(fn (array $index): string => ($index['unique'] ? 'UNIQUE ' : '')."{$index['name']}(".implode(', ', $index['columns']).')', $table->indexes),
            ];
        }

        return ['tables' => $tables, 'queries' => $queries, 'sql' => $sql];
    }
}
