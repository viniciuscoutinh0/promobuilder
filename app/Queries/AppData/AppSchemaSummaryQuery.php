<?php

declare(strict_types=1);

namespace App\Queries\AppData;

use App\Enums\AppEnvironment;
use App\Enums\BuildStatus;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppSchema;
use App\Services\Apps\AppManifest;

/**
 * The app database as the agent sees it: the preview schema, access rules and row counts of the
 * newest successful build. Never row data.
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
        $config = $project->versions()
            ->where('build_status', BuildStatus::Succeeded->value)
            ->orderByDesc('number')
            ->first(['app_config'])
            ?->app_config;
        $manifest = AppManifest::fromArray($config);
        $queries = array_map(fn (array $query): array => $query['params'], $manifest->toArray()['queries']);

        // Opening the file would create it: apps without data have none.
        if (! $this->databases->exists($project, AppEnvironment::Preview)) {
            return ['tables' => [], 'queries' => $queries];
        }

        $db = $this->databases->connect($project, AppEnvironment::Preview, readOnly: true);
        $counts = $this->schema->rowCounts($db);
        $tables = [];

        foreach ($this->schema->tables($db) as $table) {
            $tables[] = [
                'name' => $table->name,
                'access' => $manifest->access($table->name)?->value,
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
