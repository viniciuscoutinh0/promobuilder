<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\AppData\AppRowFilterData;
use App\Data\AppData\AppTableSchemaData;
use App\Data\AppData\CompiledQueryData;
use App\Data\Apps\AppContextData;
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
use Closure;
use PDO;
use PDOException;

/**
 * Reads and writes rows of an app's tables for the gateway, within what the table's AppTablePolicy
 * lets the user reach (ADR 0013). The platform columns are filled here and never taken from the app.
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

        return $this->table($context->project, $context->environment, $name, $rules, $context->user, $context->grants(...));
    }

    /**
     * A table as the "Banco" panel reaches it: every user's rows, so it works as shared.
     */
    public function panelTable(Project $project, AppEnvironment $environment, string $name, User $user): AppTableData
    {
        return $this->table($project, $environment, $name, new AppTableRulesData(TableAccess::Shared), $user, fn (): array => []);
    }

    public function list(AppTableData $table, AppRowFilterData $filter): RowsPageData
    {
        [$conditions, $bindings] = $this->conditions($table, $filter->where, $table->policy->readFilter());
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
        [$conditions, $bindings] = $this->conditions($table, [], $forWrite ? $table->policy->writeFilter() : $table->policy->readFilter());

        return $this->fetch($table, $conditions, $bindings, $id);
    }

    /**
     * @param  list<string>  $conditions
     * @param  list<mixed>  $bindings
     * @return array<string, mixed>|null
     */
    private function fetch(AppTableData $table, array $conditions, array $bindings, int $id): ?array
    {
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

        // The row just written, even when the caller cannot read it back: an anonymous visitor's answer.
        return $this->fetch($table, [], [], $id) ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public function update(AppTableData $table, int $id, array $data): ?array
    {
        $values = [...$this->storable($data), 'updated_at' => $this->now(), ...$this->changedBy($table)];
        $assignments = implode(', ', array_map(fn (string $column): string => "{$this->quote($column)} = ?", array_keys($values)));
        [$conditions, $bindings] = $this->conditions($table, [], $table->policy->writeFilter());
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
        [$conditions, $bindings] = $this->conditions($table, [], $table->policy->deleteFilter());
        $conditions[] = '"id" = ?';

        return $this->run($table, function (PDO $db) use ($table, $conditions, $bindings, $id): bool {
            $statement = $db->prepare("DELETE FROM {$this->quote($table->name)}".$this->whereClause($conditions));
            $statement->execute([...$bindings, $id]);

            return $statement->rowCount() > 0;
        });
    }

    /**
     * Runs a compiled project query on its own read-only connection. Each per-user table is shadowed
     * there by a TEMP view holding only the rows the caller reads (TEMP names resolve before main, and
     * the compiler refuses "main." prefixes), so no shape of query reaches further than the table calls.
     *
     * @param  array<string, mixed>  $parameters
     * @return list<array<string, mixed>>
     */
    public function query(AppContextData $context, CompiledQueryData $query, array $parameters): array
    {
        $limit = (int) config('promobuilder.app_databases.max_query_rows');
        $maxBytes = (int) config('promobuilder.app_databases.max_query_bytes');
        $userId = $context->user?->id;
        $db = $this->databases->connect($context->project, $context->environment);

        try {
            $existing = array_keys($this->schema->tables($db));

            foreach ($context->manifest->tables() as $table => $rules) {
                $filter = in_array($table, $existing, true) ? (new AppTablePolicy($rules, $context->user, $context->grants(...)))->readFilter() : null;

                if ($filter === null) {
                    continue;
                }

                // A view takes no bound parameters: the values go in quoted by the driver.
                [$reach, $bindings] = $filter;
                $sql = preg_replace_callback('/\?/', function () use (&$bindings, $db): string {
                    $value = array_shift($bindings);

                    return match (true) {
                        is_int($value) => (string) $value,
                        $value === null => 'NULL',
                        default => $db->quote((string) $value),
                    };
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
    private function table(Project $project, AppEnvironment $environment, string $name, AppTableRulesData $rules, ?User $user, Closure $grants): AppTableData
    {
        $key = $this->key($project, $environment);
        $this->schemas[$key] ??= $this->schema->tables($this->db($project, $environment));
        $schema = $this->schemas[$key][$name] ?? throw AppTableNotDeclared::named($name);

        return new AppTableData($project, $environment, $name, $rules, $user?->id, $schema, new AppTablePolicy($rules, $user, $grants));
    }

    /**
     * @return array<string, int|null>
     */
    private function changedBy(AppTableData $table): array
    {
        return $table->rules->isManaged() ? [AppSchemaRules::UPDATED_BY => $table->userId] : [];
    }

    /**
     * @param  array<string, mixed>  $where
     * @param  array{0: string, 1: list<mixed>}|null  $reach  the policy's filter; null for every row
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function conditions(AppTableData $table, array $where, ?array $reach): array
    {
        [$conditions, $bindings] = RowConditions::build($where);

        if ($reach !== null) {
            array_unshift($conditions, $reach[0]);
            array_unshift($bindings, ...$reach[1]);
        }

        return [$conditions, $bindings];
    }

    public function managesRow(AppTableData $table, int $id): bool
    {
        $filter = $table->policy->managedRowsFilter();

        if ($filter === null) {
            return false;
        }

        return $this->run($table, function (PDO $db) use ($table, $filter, $id): bool {
            $statement = $db->prepare("SELECT 1 FROM {$this->quote($table->name)} WHERE \"id\" = ? AND {$filter[0]}");
            $statement->execute([$id, ...$filter[1]]);

            return $statement->fetchColumn() !== false;
        });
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
