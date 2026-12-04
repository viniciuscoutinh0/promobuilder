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

/**
 * Every user's rows, with no access rules: the caller is authorized for the whole environment.
 */
final readonly class BrowseAppTableQuery
{
    public function __construct(
        private AppDatabase $databases,
        private AppSchema $schema,
    ) {}

    /**
     * @return array<string, AppTableSchemaData>
     */
    public function tables(Project $project, AppEnvironment $environment): array
    {
        $db = $this->databases->connectReadOnly($project, $environment);

        return $db === null ? [] : $this->schema->tables($db);
    }

    /**
     * $filter must name columns of $table only (checked by the caller against its schema).
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function handle(Project $project, AppEnvironment $environment, AppTableSchemaData $table, AppRowFilterData $filter): array
    {
        $db = $this->databases->connectReadOnly($project, $environment);

        if ($db === null) {
            return ['rows' => [], 'total' => 0];
        }

        [$from, $bindings] = $this->from($table, $filter);
        $count = $db->prepare("SELECT count(*) {$from}");
        $count->execute($bindings);

        $rows = $db->prepare("SELECT * {$from}{$this->order($filter)} LIMIT ? OFFSET ?");
        $rows->execute([...$bindings, $filter->perPage, ($filter->page - 1) * $filter->perPage]);

        return ['rows' => $rows->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function cursor(Project $project, AppEnvironment $environment, AppTableSchemaData $table, AppRowFilterData $filter): Generator
    {
        $db = $this->databases->connectReadOnly($project, $environment);

        if ($db === null) {
            return;
        }

        [$from, $bindings] = $this->from($table, $filter);
        $statement = $db->prepare("SELECT * {$from}{$this->order($filter)}");
        $statement->execute($bindings);

        while (($row = $statement->fetch()) !== false) {
            yield $row;
        }
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function from(AppTableSchemaData $table, AppRowFilterData $filter): array
    {
        [$conditions, $bindings] = RowConditions::build($filter->where);

        return ['FROM '.AppSchemaRules::quote($table->name).RowConditions::where($conditions), $bindings];
    }

    private function order(AppRowFilterData $filter): string
    {
        $direction = $filter->direction === 'desc' ? 'DESC' : 'ASC';

        return ' ORDER BY '.AppSchemaRules::quote($filter->orderBy)." {$direction}, \"id\" {$direction}";
    }
}
