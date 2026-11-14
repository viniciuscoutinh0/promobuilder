<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\AppData\AppRowFilterData;
use App\Data\AppData\AppTableSchemaData;
use App\Data\Apps\AppTableData;
use App\Enums\AppEnvironment;
use App\Enums\TableAccess;
use App\Exceptions\Apps\AppDatabaseBusy;
use App\Exceptions\Apps\AppDatabaseFull;
use App\Exceptions\Apps\AppQueryOutOfDate;
use App\Exceptions\Apps\AppResultTooLarge;
use App\Exceptions\Apps\AppRowRejected;
use App\Exceptions\Apps\AppTableNotDeclared;
use App\Models\Project;
use PDO;
use PDOException;

/**
 * Reads and writes rows of an app's tables for the gateway. Per-user tables are always filtered by
 * owner_id; the platform columns are filled here and never taken from the app.
 */
final class AppTableStore
{
    /** @var array<string, PDO> */
    private array $connections = [];

    /** @var array<string, array<string, AppTableSchemaData>> */
    private array $schemas = [];

    public function __construct(
        private readonly AppDatabase $databases,
        private readonly AppSchema $schema,
    ) {}

    public function schemaOf(AppTableData $table): AppTableSchemaData
    {
        $key = $this->key($table->project, $table->environment);
        $this->schemas[$key] ??= $this->schema->tables($this->db($table->project, $table->environment));

        // Declared in the manifest but gone from the database (dropped by a later migration).
        return $this->schemas[$key][$table->name] ?? throw AppTableNotDeclared::named($table->name);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, hasMore: bool}
     */
    public function list(AppTableData $table, AppRowFilterData $filter): array
    {
        [$conditions, $bindings] = $this->conditions($table, $filter->where);
        $columns = $filter->select === [] ? '*' : implode(', ', array_map($this->quote(...), $filter->select));
        $direction = $filter->direction === 'desc' ? 'DESC' : 'ASC';

        $sql = "SELECT {$columns} FROM {$this->quote($table->name)}".$this->whereClause($conditions)
            ." ORDER BY {$this->quote($filter->orderBy)} {$direction}, \"id\" {$direction} LIMIT ? OFFSET ?";

        $rows = $this->run($table, function (PDO $db) use ($sql, $bindings, $filter): array {
            $statement = $db->prepare($sql);
            $statement->execute([...$bindings, $filter->perPage + 1, ($filter->page - 1) * $filter->perPage]);

            return $statement->fetchAll();
        });

        return ['rows' => array_slice($rows, 0, $filter->perPage), 'hasMore' => count($rows) > $filter->perPage];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(AppTableData $table, int $id): ?array
    {
        [$conditions, $bindings] = $this->conditions($table, []);
        $conditions[] = '"id" = ?';

        $row = $this->run($table, function (PDO $db) use ($table, $conditions, $bindings, $id): mixed {
            $statement = $db->prepare("SELECT * FROM {$this->quote($table->name)}".$this->whereClause($conditions));
            $statement->execute([...$bindings, $id]);

            return $statement->fetch();
        });

        return is_array($row) ? $row : null;
    }

    /**
     * @param  array<string, mixed>  $data  Validated column => value, platform columns excluded.
     * @return array<string, mixed>
     */
    public function insert(AppTableData $table, array $data): array
    {
        $now = $this->now();
        $values = [...$this->storable($data), 'owner_id' => $table->userId, 'created_at' => $now, 'updated_at' => $now];
        $columns = implode(', ', array_map($this->quote(...), array_keys($values)));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));

        $id = $this->run($table, function (PDO $db) use ($table, $columns, $placeholders, $values): int {
            $db->prepare("INSERT INTO {$this->quote($table->name)} ({$columns}) VALUES ({$placeholders})")->execute(array_values($values));

            return (int) $db->lastInsertId();
        });

        return $this->find($table, $id) ?? [];
    }

    /**
     * @param  array<string, mixed>  $data  Validated column => value, platform columns excluded.
     * @return array<string, mixed>|null Null when the row does not exist for this user.
     */
    public function update(AppTableData $table, int $id, array $data): ?array
    {
        $values = [...$this->storable($data), 'updated_at' => $this->now()];
        $assignments = implode(', ', array_map(fn (string $column): string => "{$this->quote($column)} = ?", array_keys($values)));
        [$conditions, $bindings] = $this->conditions($table, []);
        $conditions[] = '"id" = ?';

        $changed = $this->run($table, function (PDO $db) use ($table, $assignments, $conditions, $values, $bindings, $id): int {
            $statement = $db->prepare("UPDATE {$this->quote($table->name)} SET {$assignments}".$this->whereClause($conditions));
            $statement->execute([...array_values($values), ...$bindings, $id]);

            return $statement->rowCount();
        });

        return $changed === 0 ? null : $this->find($table, $id);
    }

    public function delete(AppTableData $table, int $id): bool
    {
        [$conditions, $bindings] = $this->conditions($table, []);
        $conditions[] = '"id" = ?';

        return $this->run($table, function (PDO $db) use ($table, $conditions, $bindings, $id): bool {
            $statement = $db->prepare("DELETE FROM {$this->quote($table->name)}".$this->whereClause($conditions));
            $statement->execute([...$bindings, $id]);

            return $statement->rowCount() > 0;
        });
    }

    /**
     * Runs a compiled project query on its own read-only connection. Each per-user table is shadowed
     * there by a TEMP view holding only the caller's rows (TEMP names resolve before main, and the
     * compiler refuses "main." prefixes), so no shape of query can read other users' rows.
     *
     * @param  array{sql: string, params: list<string>}  $query
     * @param  array<string, mixed>  $parameters  Declared parameters, validated.
     * @param  list<string>  $perUserTables
     * @return list<array<string, mixed>>
     */
    public function query(Project $project, AppEnvironment $environment, array $query, array $parameters, int $userId, array $perUserTables): array
    {
        $limit = (int) config('promobuilder.app_databases.max_query_rows');
        $maxBytes = (int) config('promobuilder.app_databases.max_query_bytes');
        $db = $this->databases->connect($project, $environment);

        try {
            $existing = array_keys($this->schema->tables($db));

            foreach (array_intersect($perUserTables, $existing) as $table) {
                $db->exec("CREATE TEMP VIEW {$this->quote($table)} AS SELECT * FROM main.{$this->quote($table)} WHERE \"owner_id\" = ".(int) $userId);
            }

            $db->exec('PRAGMA query_only = ON');

            $statement = $db->prepare("SELECT * FROM ({$query['sql']}) LIMIT {$limit}");
            $bindings = [...$this->storable($parameters), AppQueryCompiler::CURRENT_USER => $userId];

            foreach (SqlStatements::parameters($query['sql']) as $name) {
                $statement->bindValue(':'.$name, $bindings[$name] ?? null);
            }

            $statement->execute();
            $rows = [];
            $bytes = 0;

            // Row by row, so one huge result stops at the cap instead of filling the memory.
            while (($row = $statement->fetch()) !== false) {
                $bytes += strlen((string) json_encode($row));

                if ($bytes > $maxBytes) {
                    throw AppResultTooLarge::over($maxBytes);
                }

                $rows[] = $row;
            }

            return $rows;
        } catch (PDOException $exception) {
            throw $this->translate($exception);
        }
    }

    /**
     * Per-user tables only show the caller's rows; the where filter adds validated conditions.
     *
     * @param  array<string, mixed>  $where
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function conditions(AppTableData $table, array $where): array
    {
        $conditions = [];
        $bindings = [];

        if ($table->access === TableAccess::PerUser) {
            $conditions[] = '"owner_id" = ?';
            $bindings[] = $table->userId;
        }

        foreach ($where as $column => $condition) {
            $quoted = $this->quote((string) $column);

            foreach (is_array($condition) ? $condition : ['eq' => $condition] as $operator => $value) {
                $value = is_bool($value) ? (int) $value : $value;

                if (($operator === 'eq' || $operator === 'ne') && $value === null) {
                    $conditions[] = $quoted.($operator === 'eq' ? ' IS NULL' : ' IS NOT NULL');

                    continue;
                }

                [$sql, $values] = match ($operator) {
                    'eq' => ["{$quoted} = ?", [$value]],
                    'ne' => ["({$quoted} <> ? OR {$quoted} IS NULL)", [$value]],
                    'gt' => ["{$quoted} > ?", [$value]],
                    'gte' => ["{$quoted} >= ?", [$value]],
                    'lt' => ["{$quoted} < ?", [$value]],
                    'lte' => ["{$quoted} <= ?", [$value]],
                    'in' => ["{$quoted} IN (".implode(', ', array_fill(0, count((array) $value), '?')).')', array_map(fn (mixed $item): mixed => is_bool($item) ? (int) $item : $item, (array) $value)],
                    'contains' => ["{$quoted} LIKE ? ESCAPE '\\'", ['%'.$this->escapeLike((string) $value).'%']],
                    'startsWith' => ["{$quoted} LIKE ? ESCAPE '\\'", [$this->escapeLike((string) $value).'%']],
                    'isNull' => [$quoted.($value ? ' IS NULL' : ' IS NOT NULL'), []],
                };

                $conditions[] = $sql;
                array_push($bindings, ...$values);
            }
        }

        return [$conditions, $bindings];
    }

    /**
     * @param  list<string>  $conditions
     */
    private function whereClause(array $conditions): string
    {
        return $conditions === [] ? '' : ' WHERE '.implode(' AND ', $conditions);
    }

    /**
     * Booleans as 0/1 and lists or objects as JSON text: the conventions of the app schema.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function storable(array $values): array
    {
        return array_map(fn (mixed $value): mixed => match (true) {
            is_bool($value) => (int) $value,
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            default => $value,
        }, $values);
    }

    /**
     * @template T
     *
     * @param  callable(PDO): T  $callback
     * @return T
     */
    private function run(AppTableData $table, callable $callback): mixed
    {
        try {
            return $callback($this->db($table->project, $table->environment));
        } catch (PDOException $exception) {
            throw $this->translate($exception);
        }
    }

    private function translate(PDOException $exception): \Throwable
    {
        $code = (int) ($exception->errorInfo[1] ?? 0) & 0xFF;
        $message = (string) preg_replace('/^SQLSTATE\[\w+\]: [^:]+: \d+ /', '', $exception->getMessage());

        return match ($code) {
            1 => AppQueryOutOfDate::because($message, $exception),  // SQLITE_ERROR: no such table/column
            19 => AppRowRejected::because($message, $exception),   // SQLITE_CONSTRAINT (incl. STRICT type errors)
            13 => AppDatabaseFull::because($exception),             // SQLITE_FULL: max_page_count reached
            5, 6 => AppDatabaseBusy::because($exception),           // SQLITE_BUSY, SQLITE_LOCKED
            default => $exception,
        };
    }

    private function db(Project $project, AppEnvironment $environment): PDO
    {
        return $this->connections[$this->key($project, $environment)] ??= $this->databases->connect($project, $environment);
    }

    private function key(Project $project, AppEnvironment $environment): string
    {
        return $project->id.':'.$environment->value;
    }

    /**
     * Names reaching this point were validated against the schema; quoting keeps them identifiers.
     */
    private function quote(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function now(): string
    {
        return now()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
