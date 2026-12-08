<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\AppData\AppRowFilterData;
use App\Data\AppData\AppTableSchemaData;
use App\Data\AppData\CompiledQueryData;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppRowManagementData;
use App\Data\Apps\AppTableData;
use App\Data\Apps\AppTableRulesData;
use App\Data\Apps\RowsPageData;
use App\Enums\AppEnvironment;
use App\Enums\TableAccess;
use App\Exceptions\Apps\AppDatabaseBusy;
use App\Exceptions\Apps\AppDatabaseFull;
use App\Exceptions\Apps\AppQueryOutOfDate;
use App\Exceptions\Apps\AppResultTooLarge;
use App\Exceptions\Apps\AppRowRejected;
use App\Exceptions\Apps\AppTableNotDeclared;
use App\Models\Project;
use App\Models\User;
use PDO;
use PDOException;

/**
 * Reads and writes rows of an app's tables for the gateway. Per-user tables are filtered by owner_id,
 * except for the roles that manage them, who read and change every row but still delete only
 * their own (ADR 0013). The platform columns are filled here and never taken from the app.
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

    /**
     * A table the app declared, as the calling user reaches it.
     */
    public function appTable(AppContextData $context, string $name): AppTableData
    {
        $rules = $context->manifest->table($name) ?? throw AppTableNotDeclared::named($name);

        return $this->table($context->project, $context->environment, $name, $rules, $context->user->id,
            $rules->managementFor($context->grants(), $context->user), $rules->readingFor($context->grants(), $context->user));
    }

    /**
     * A table as the "Banco" panel reaches it: every user's rows, so it works as shared.
     */
    public function panelTable(Project $project, AppEnvironment $environment, string $name, User $user): AppTableData
    {
        return $this->table($project, $environment, $name, new AppTableRulesData(TableAccess::Shared), $user->id);
    }

    public function list(AppTableData $table, AppRowFilterData $filter): RowsPageData
    {
        [$conditions, $bindings] = $this->conditions($table, $filter->where);
        $columns = $filter->select === [] ? '*' : implode(', ', array_map($this->quote(...), $filter->select));

        $sql = "SELECT {$columns} FROM {$this->quote($table->name)}".$this->whereClause($conditions).RowConditions::orderBy($filter).' LIMIT ? OFFSET ?';

        $rows = $this->run($table, function (PDO $db) use ($sql, $bindings, $filter): array {
            $statement = $db->prepare($sql);
            $statement->execute([...$bindings, $filter->perPage + 1, $filter->offset()]);

            return $statement->fetchAll();
        });

        return RowsPageData::fromOneExtraRow($rows, $filter->page, $filter->perPage);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(AppTableData $table, int $id, bool $forWrite = false): ?array
    {
        [$conditions, $bindings] = $this->conditions($table, [], $forWrite);
        $conditions[] = '"id" = ?';

        $row = $this->run($table, function (PDO $db) use ($table, $conditions, $bindings, $id): mixed {
            $statement = $db->prepare("SELECT * FROM {$this->quote($table->name)}".$this->whereClause($conditions));
            $statement->execute([...$bindings, $id]);

            return $statement->fetch();
        });

        return is_array($row) ? $row : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function insert(AppTableData $table, array $data): array
    {
        $now = $this->now();
        $values = [...$this->storable($data), 'owner_id' => $table->userId, 'created_at' => $now, 'updated_at' => $now, ...$this->changedBy($table)];
        $columns = implode(', ', array_map($this->quote(...), array_keys($values)));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));

        $id = $this->run($table, function (PDO $db) use ($table, $columns, $placeholders, $values): int {
            $db->prepare("INSERT INTO {$this->quote($table->name)} ({$columns}) VALUES ({$placeholders})")->execute(array_values($values));

            return (int) $db->lastInsertId();
        });

        return $this->find($table, $id) ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public function update(AppTableData $table, int $id, array $data): ?array
    {
        $values = [...$this->storable($data), 'updated_at' => $this->now(), ...$this->changedBy($table)];
        $assignments = implode(', ', array_map(fn (string $column): string => "{$this->quote($column)} = ?", array_keys($values)));
        [$conditions, $bindings] = $this->conditions($table, [], forWrite: true);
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
        // Managing a table is reading and changing every row, never deleting someone else's.
        [$conditions, $bindings] = $table->deletesOnlyOwnRows() ? [['"owner_id" = ?'], [$table->userId]] : [[], []];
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
     * @param  array<string, mixed>  $parameters
     * @return list<array<string, mixed>>
     */
    public function query(AppContextData $context, CompiledQueryData $query, array $parameters): array
    {
        $limit = (int) config('promobuilder.app_databases.max_query_rows');
        $maxBytes = (int) config('promobuilder.app_databases.max_query_bytes');
        $userId = $context->user->id;
        $db = $this->databases->connect($context->project, $context->environment);

        try {
            $existing = array_keys($this->schema->tables($db));

            foreach (array_intersect($context->manifest->perUserTables(), $existing) as $table) {
                /** @var AppTableRulesData $rules */
                $rules = $context->manifest->table($table);
                $management = $rules->readingFor($context->grants(), $context->user);

                if ($management->everyRow) {
                    continue;
                }

                // A view takes no bound parameters: the values go in quoted by the driver.
                [$reach, $bindings] = $this->reach($userId, $management);
                $sql = preg_replace_callback('/\?/', function () use (&$bindings, $db): string {
                    $value = array_shift($bindings);

                    return is_int($value) ? (string) $value : $db->quote((string) $value);
                }, $reach);

                $db->exec("CREATE TEMP VIEW {$this->quote($table)} AS SELECT * FROM main.{$this->quote($table)} WHERE {$sql}");
            }

            $db->exec('PRAGMA query_only = ON');

            $statement = $db->prepare("SELECT * FROM ({$query->sql}) LIMIT {$limit}");
            $bindings = [...$this->storable($parameters), AppQueryCompiler::CURRENT_USER => $userId];

            foreach (SqlStatements::parameters($query->sql) as $name) {
                $statement->bindValue(':'.$name, $bindings[$name] ?? null);
            }

            $statement->execute();
            $rows = [];
            $bytes = 0;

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
     * Declared in the manifest but gone from the database (dropped by a later migration) is not
     * declared either.
     */
    private function table(Project $project, AppEnvironment $environment, string $name, AppTableRulesData $rules, int $userId, AppRowManagementData $management = new AppRowManagementData, AppRowManagementData $reading = new AppRowManagementData): AppTableData
    {
        $key = $this->key($project, $environment);
        $this->schemas[$key] ??= $this->schema->tables($this->db($project, $environment));
        $schema = $this->schemas[$key][$name] ?? throw AppTableNotDeclared::named($name);

        return new AppTableData($project, $environment, $name, $rules, $userId, $schema, $management, $reading);
    }

    /**
     * @return array<string, int>
     */
    private function changedBy(AppTableData $table): array
    {
        return $table->tracksChanges() ? [AppSchemaRules::UPDATED_BY => $table->userId] : [];
    }

    /**
     * @param  array<string, mixed>  $where
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function conditions(AppTableData $table, array $where, bool $forWrite = false): array
    {
        [$conditions, $bindings] = RowConditions::build($where);
        $others = $table->reachOf($forWrite);

        if ($others !== null) {
            [$reach, $reachBindings] = $this->reach($table->userId, $others);
            array_unshift($conditions, $reach);
            array_unshift($bindings, ...$reachBindings);
        }

        return [$conditions, $bindings];
    }

    /**
     * Whether the user manages this row through a condition (the rows they reach but do not own).
     */
    public function managesRow(AppTableData $table, int $id): bool
    {
        if ($table->management->everyRow) {
            return true;
        }

        if ($table->management->conditions === []) {
            return false;
        }

        [$clause, $bindings] = $this->managedRows($table->userId, $table->management);

        return $this->run($table, function (PDO $db) use ($table, $clause, $bindings, $id): bool {
            $statement = $db->prepare("SELECT 1 FROM {$this->quote($table->name)} WHERE \"id\" = ? AND {$clause}");
            $statement->execute([$id, ...$bindings]);

            return $statement->fetchColumn() !== false;
        });
    }

    /**
     * The rows a user reaches in a per-user table: their own, plus those they manage.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function reach(int $userId, AppRowManagementData $management): array
    {
        if ($management->conditions === []) {
            return ['"owner_id" = ?', [$userId]];
        }

        [$managed, $bindings] = $this->managedRows($userId, $management);

        return ["(\"owner_id\" = ? OR {$managed})", [$userId, ...$bindings]];
    }

    /**
     * The rows a user manages through conditions: never their own, so nobody approves what they filed.
     * Values compare case-insensitively, as emails and departments are typed in many ways.
     *
     * @return array{0: string, 1: list<string|int>}
     */
    private function managedRows(int $userId, AppRowManagementData $management): array
    {
        $clauses = [];
        $bindings = [];

        foreach ($management->conditions as $condition) {
            $clauses[] = '('.implode(' AND ', array_map(fn (string $column): string => "lower({$this->quote($column)}) = lower(?)", array_keys($condition))).')';
            array_push($bindings, ...array_values($condition));
        }

        return ['(('.implode(' OR ', $clauses).') AND "owner_id" IS NOT ?)', [...$bindings, $userId]];
    }

    /**
     * @param  list<string>  $conditions
     */
    private function whereClause(array $conditions): string
    {
        return RowConditions::where($conditions);
    }

    /**
     * Whether a value the app sends is what the column already holds, once stored the same way.
     */
    public function sameValue(mixed $stored, mixed $sent): bool
    {
        $sent = $this->storable(['value' => $sent])['value'];

        return $stored === null || $sent === null ? $stored === $sent : (string) $stored === (string) $sent;
    }

    /**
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
        $message = SqliteErrors::message($exception);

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

    private function quote(string $name): string
    {
        return AppSchemaRules::quote($name);
    }

    private function now(): string
    {
        return now()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
