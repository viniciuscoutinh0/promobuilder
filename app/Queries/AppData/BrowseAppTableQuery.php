<?php

declare(strict_types=1);

namespace App\Queries\AppData;

use App\Data\AppData\AppRowFilterData;
use App\Data\AppData\AppTableSchemaData;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppSchema;
use App\Services\AppData\AppSchemaRules;
use App\Services\AppData\RowConditions;
use Generator;
use InvalidArgumentException;
use PDO;

/**
 * The "Banco" panel's view of an app table: every user's rows (no access rules: the caller is
 * authorized for the whole environment), with the total for pagination. Read-only connection.
 */
final readonly class BrowseAppTableQuery
{
    public function __construct(
        private AppDatabase $databases,
        private AppSchema $schema,
    ) {}

    /**
     * @return array<string, AppTableSchemaData> Empty when the environment has no database yet.
     */
    public function tables(Project $project, AppEnvironment $environment): array
    {
        // Opening the file would create it.
        if (! $this->databases->exists($project, $environment)) {
            return [];
        }

        return $this->schema->tables($this->databases->connect($project, $environment, readOnly: true));
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function handle(Project $project, AppEnvironment $environment, string $table, AppRowFilterData $filter): array
    {
        [$db, $from, $bindings] = $this->prepare($project, $environment, $table, $filter);

        $count = $db->prepare("SELECT count(*) {$from}");
        $count->execute($bindings);

        $rows = $db->prepare("SELECT * {$from}{$this->order($filter)} LIMIT ? OFFSET ?");
        $rows->execute([...$bindings, $filter->perPage, ($filter->page - 1) * $filter->perPage]);

        return ['rows' => $rows->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /**
     * Every row matching the filter, one at a time (CSV export).
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function cursor(Project $project, AppEnvironment $environment, string $table, AppRowFilterData $filter): Generator
    {
        [$db, $from, $bindings] = $this->prepare($project, $environment, $table, $filter);

        $statement = $db->prepare("SELECT * {$from}{$this->order($filter)}");
        $statement->execute($bindings);

        while (($row = $statement->fetch()) !== false) {
            yield $row;
        }
    }

    /**
     * @return array{0: PDO, 1: string, 2: list<mixed>}
     */
    private function prepare(Project $project, AppEnvironment $environment, string $table, AppRowFilterData $filter): array
    {
        $schema = $this->tables($project, $environment)[$table] ?? throw new InvalidArgumentException("Unknown table \"{$table}\".");
        $unknown = array_diff([...array_keys($filter->where), $filter->orderBy], $schema->columnNames());

        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown columns: '.implode(', ', $unknown).'.');
        }

        [$conditions, $bindings] = RowConditions::build($filter->where);
        $db = $this->databases->connect($project, $environment, readOnly: true);

        return [$db, 'FROM '.AppSchemaRules::quote($table).RowConditions::where($conditions), $bindings];
    }

    private function order(AppRowFilterData $filter): string
    {
        $direction = $filter->direction === 'desc' ? 'DESC' : 'ASC';

        return ' ORDER BY '.AppSchemaRules::quote($filter->orderBy)." {$direction}, \"id\" {$direction}";
    }
}
