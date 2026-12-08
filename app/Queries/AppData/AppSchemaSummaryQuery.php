<?php

declare(strict_types=1);

namespace App\Queries\AppData;

use App\Data\Apps\AppManifestData;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppSchema;

/**
 * What the agent sees of the app database: never row data.
 */
final readonly class AppSchemaSummaryQuery
{
    public function __construct(
        private AppDatabase $databases,
        private AppSchema $schema,
    ) {}

    /**
     * @return array{tables: list<array{name: string, access: ?string, rows: int, columns: list<string>, indexes: list<string>}>, queries: array<string, list<string>>}
     */
    public function handle(Project $project): array
    {
        /** @var array<string, mixed>|null $config */
        $config = $project->latestBuiltVersion()->first(['versions.app_config'])?->app_config;
        $manifest = AppManifestData::fromArray($config);
        $queries = $manifest->queryParameters();

        $db = $this->databases->connectReadOnly($project, AppEnvironment::Preview);

        if ($db === null) {
            return ['tables' => [], 'queries' => $queries];
        }

        $counts = $this->schema->rowCounts($db);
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

        return ['tables' => $tables, 'queries' => $queries];
    }
}
