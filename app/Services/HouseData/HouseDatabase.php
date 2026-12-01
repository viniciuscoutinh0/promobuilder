<?php

declare(strict_types=1);

namespace App\Services\HouseData;

use App\Data\HouseData\DatasetFilterData;
use App\Enums\ColumnType;
use App\Enums\DbDriver;
use App\Exceptions\HouseData\HouseDatabaseBusy;
use App\Exceptions\HouseData\HouseDatabaseUnavailable;
use App\Exceptions\HouseData\HouseDatabaseWritable;
use App\Exceptions\HouseData\InvalidDataset;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\SQLiteDatabaseDoesNotExistException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;

/**
 * Reads from the house databases registered by admins. Writes are prevented by the read-only login,
 * which test() verifies on SQL Server; named queries also run in a transaction that is always rolled
 * back, and ReadOnlySql rejects non-read SQL when it is saved. None of these alone is a guarantee.
 */
final class HouseDatabase
{
    /**
     * SQL Server permissions that mean the login can change data or run code.
     */
    private const array WRITE_PERMISSIONS = ['INSERT', 'UPDATE', 'DELETE', 'ALTER', 'CONTROL', 'EXECUTE', 'TAKE OWNERSHIP', 'CREATE TABLE', 'CREATE PROCEDURE', 'ALTER ANY SCHEMA'];

    /**
     * @var array<int, string> DbConnection id => name of the Laravel connection opened for it.
     */
    private static array $opened = [];

    /**
     * Checks that the connection answers and, on SQL Server, that its login cannot write.
     */
    public function test(DbConnection $connection): void
    {
        $granted = $this->attempt($connection, function (ConnectionInterface $db) use ($connection): array {
            if ($connection->driver !== DbDriver::Sqlsrv) {
                $db->select('select 1 as ok');

                return [];
            }

            $rows = $db->select("select permission_name from fn_my_permissions(null, 'DATABASE')");
            $admin = (bool) ($db->selectOne("select is_srvrolemember('sysadmin') as is_admin")?->is_admin ?? false);
            $names = array_map(fn (object $row): string => strtoupper((string) $row->permission_name), $rows);

            return [...array_values(array_intersect(self::WRITE_PERMISSIONS, $names)), ...($admin ? ['sysadmin'] : [])];
        }, requireActive: false);

        if ($granted !== []) {
            throw HouseDatabaseWritable::for($connection, $granted);
        }
    }

    /**
     * Tables and views an admin may expose, schema-qualified on SQL Server (dbo.Produtos).
     *
     * @return list<string>
     */
    public function sources(DbConnection $connection): array
    {
        return Cache::remember($this->cacheKey($connection, 'sources'), 60, fn (): array => $this->attempt($connection, function (ConnectionInterface $db) use ($connection): array {
            $schema = $db->getSchemaBuilder();
            $names = [];

            foreach ([...$schema->getTables(), ...$schema->getViews()] as $source) {
                $names[] = $connection->driver === DbDriver::Sqlsrv
                    ? $source['schema'].'.'.$source['name']
                    : $source['name'];
            }

            $names = array_values(array_unique(array_filter($names, fn (string $name): bool => ! str_starts_with($name, 'sqlite_'))));
            sort($names);

            return $names;
        }, requireActive: false));
    }

    /**
     * Columns an app can use; binary and other non-JSON types are left out.
     *
     * @return array<string, ColumnType>
     */
    public function columns(DbConnection $connection, string $source): array
    {
        /** @var array<string, string> $types */
        $types = Cache::remember($this->cacheKey($connection, 'columns:'.$source), 60, fn (): array => $this->attempt($connection, function (ConnectionInterface $db) use ($source): array {
            $columns = [];

            foreach ($db->getSchemaBuilder()->getColumns($source) as $column) {
                $type = ColumnType::fromSqlType($column['type_name']);

                if ($type !== null) {
                    $columns[$column['name']] = $type->value;
                }
            }

            return $columns;
        }, requireActive: false));

        return array_map(fn (string $type): ColumnType => ColumnType::from($type), $types);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, hasMore: bool}
     */
    public function selectDataset(Dataset $dataset, DatasetFilterData $filter): array
    {
        $types = $dataset->columnTypes();
        $first = (string) array_key_first($types);
        $orderBy = $filter->orderBy ?? $first;

        // The gateway validates too; the service never reaches a column the admin did not expose.
        $hidden = array_diff([...array_keys($filter->where), $orderBy], array_keys($types));

        if ($hidden !== []) {
            throw InvalidDataset::unknownColumns(array_values($hidden));
        }

        $perPage = max(1, min($filter->perPage, (int) config('promobuilder.house_data.max_page_size')));
        $page = max(1, $filter->page);

        return $this->attempt($dataset->connection, function (ConnectionInterface $db) use ($dataset, $filter, $types, $orderBy, $first, $page, $perPage): array {
            $query = $db->table($dataset->source)->select(array_keys($types));

            foreach ($filter->where as $column => $condition) {
                $this->applyCondition($query, $column, $condition);
            }

            $direction = $filter->direction === 'desc' ? 'desc' : 'asc';
            $query->orderBy($orderBy, $direction);

            // A stable tie-break, so OFFSET pages do not repeat or skip rows.
            if ($orderBy !== $first) {
                $query->orderBy($first, $direction);
            }

            // One extra row tells whether another page exists, without a COUNT over a large table.
            $rows = $query->offset(($page - 1) * $perPage)->limit($perPage + 1)->get();

            return [
                'rows' => $rows->take($perPage)->map(fn (object $row): array => $this->typed((array) $row, $types))->values()->all(),
                'hasMore' => $rows->count() > $perPage,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $parameters  Already validated against the query's parameters.
     * @return list<array<string, mixed>>
     */
    public function runQuery(NamedQuery $query, array $parameters): array
    {
        $limit = (int) config('promobuilder.house_data.max_query_rows');
        $statement = app(ReadOnlySql::class)->positional($query->sql);
        $bindings = array_map(fn (string $name): mixed => $parameters[$name] ?? null, $statement['names']);
        // Described queries return typed values like datasets (SQL Server sends decimals as strings).
        $types = [];
        foreach ($query->columns ?? [] as $column) {
            $types[$column['name']] = ColumnType::from($column['type']);
        }

        return $this->attempt($query->connection, function (ConnectionInterface $db) use ($statement, $bindings, $limit, $types): array {
            $rows = [];
            $db->beginTransaction();

            try {
                foreach ($db->cursor($statement['sql'], $bindings) as $row) {
                    $rows[] = $types === [] ? (array) $row : $this->typed((array) $row, $types);

                    if (count($rows) >= $limit) {
                        break;
                    }
                }
            } finally {
                $db->rollBack();
            }

            return $rows;
        });
    }

    /**
     * Columns a named query returns, asked to the database without reading any row: SQL Server
     * describes the statement (sp_describe_first_result_set); SQLite (dev and tests only) runs it
     * with null parameters in a rolled back transaction and reads the column metadata.
     *
     * @param  list<array{name: string, type: string, required?: bool}>  $parameters
     * @return list<array{name: string, type: string}> Columns an app cannot use as JSON are left out.
     */
    public function describeQuery(DbConnection $connection, string $sql, array $parameters): array
    {
        return $this->attempt($connection, function (ConnectionInterface $db) use ($connection, $sql, $parameters): array {
            $described = $connection->driver === DbDriver::Sqlsrv
                ? $this->describeOnSqlServer($db, $sql, $parameters)
                : $this->describeOnSqlite($db, $sql);

            $columns = [];
            foreach ($described as $name => $sqlType) {
                $type = ColumnType::fromSqlType($sqlType);

                if ($type !== null) {
                    $columns[] = ['name' => $name, 'type' => $type->value];
                }
            }

            return $columns;
        }, requireActive: false);
    }

    /**
     * @param  list<array{name: string, type: string, required?: bool}>  $parameters
     * @return array<string, string> column => SQL type
     */
    private function describeOnSqlServer(ConnectionInterface $db, string $sql, array $parameters): array
    {
        $declarations = implode(', ', array_map(fn (array $parameter): string => '@'.$parameter['name'].' '.match (ColumnType::from($parameter['type'])) {
            ColumnType::Integer => 'bigint',
            ColumnType::Decimal => 'decimal(38, 10)',
            ColumnType::Boolean => 'bit',
            ColumnType::Date => 'date',
            ColumnType::DateTime => 'datetime2',
            ColumnType::String => 'nvarchar(4000)',
        }, $parameters));

        $columns = [];
        foreach ($db->select('exec sp_describe_first_result_set @tsql = ?, @params = ?', [app(ReadOnlySql::class)->atNamed($sql), $declarations]) as $row) {
            if (! (bool) $row->is_hidden && $row->name !== null) {
                $columns[(string) $row->name] = (string) $row->system_type_name;
            }
        }

        return $columns;
    }

    /**
     * @return array<string, string> column => SQL type
     */
    private function describeOnSqlite(ConnectionInterface $db, string $sql): array
    {
        $statement = app(ReadOnlySql::class)->positional($sql);
        /** @var Connection $db */
        $pdo = $db->getPdo();
        $pdo->beginTransaction();

        try {
            $prepared = $pdo->prepare($statement['sql']);
            $prepared->execute(array_fill(0, count($statement['names']), null));
            $columns = [];

            for ($index = 0; $index < $prepared->columnCount(); $index++) {
                $meta = $prepared->getColumnMeta($index) ?: [];
                // Expressions have no declared type: SQLite only knows the value's storage class.
                $columns[(string) ($meta['name'] ?? $index)] = (string) ($meta['sqlite:decl_type'] ?? match ($meta['native_type'] ?? null) {
                    'integer' => 'integer',
                    'double' => 'real',
                    default => 'text',
                });
            }

            return $columns;
        } finally {
            $pdo->rollBack();
        }
    }

    /**
     * @param  scalar|null|array<string, mixed>  $condition
     */
    private function applyCondition(Builder $query, string $column, mixed $condition): void
    {
        if (! is_array($condition)) {
            $condition === null ? $query->whereNull($column) : $query->where($column, '=', $condition);

            return;
        }

        foreach ($condition as $operator => $value) {
            $like = 'lower('.$query->getGrammar()->wrap($column).") like ? escape '!'";

            match ($operator) {
                'eq' => $value === null ? $query->whereNull($column) : $query->where($column, '=', $value),
                'ne' => $value === null ? $query->whereNotNull($column) : $query->where($column, '<>', $value),
                'gt' => $query->where($column, '>', $value),
                'gte' => $query->where($column, '>=', $value),
                'lt' => $query->where($column, '<', $value),
                'lte' => $query->where($column, '<=', $value),
                // Same case rule on both engines: lower() on both sides (.ai/rules/database.md).
                'contains' => $query->whereRaw($like, ['%'.$this->escapeLike(mb_strtolower((string) $value)).'%']),
                'startsWith' => $query->whereRaw($like, [$this->escapeLike(mb_strtolower((string) $value)).'%']),
                'in' => $query->whereIn($column, (array) $value),
                default => throw InvalidDataset::unknownOperator((string) $operator),
            };
        }
    }

    private function escapeLike(string $value): string
    {
        // "[" is a wildcard on SQL Server only; an explicit ESCAPE character works on both engines.
        return str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $value);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, ColumnType>  $types
     * @return array<string, mixed>
     */
    private function typed(array $row, array $types): array
    {
        foreach ($types as $column => $type) {
            $value = $row[$column] ?? null;

            $row[$column] = $value === null ? null : match ($type) {
                ColumnType::Integer => (int) $value,
                ColumnType::Decimal => (float) $value,
                ColumnType::Boolean => (bool) $value,
                default => mb_convert_encoding((string) $value, 'UTF-8', 'UTF-8'),
            };
        }

        return $row;
    }

    /**
     * @template T
     *
     * @param  callable(ConnectionInterface): T  $callback
     * @return T
     */
    private function attempt(DbConnection $connection, callable $callback, bool $requireActive = true): mixed
    {
        if ($requireActive && ! $connection->is_active) {
            throw HouseDatabaseUnavailable::inactive($connection);
        }

        $slot = $this->acquireSlot($connection);

        try {
            return $callback($this->connect($connection));
        } catch (QueryException|PDOException|SQLiteDatabaseDoesNotExistException $exception) {
            throw HouseDatabaseUnavailable::for($connection, $exception);
        } finally {
            $slot->release();
        }
    }

    /**
     * At most max_concurrent_queries open queries per house database, across all workers.
     */
    private function acquireSlot(DbConnection $connection): Lock
    {
        $slots = (int) config('promobuilder.house_data.max_concurrent_queries');
        $ttl = (int) config('promobuilder.house_data.query_timeout_seconds') + 10;

        for ($slot = 0; $slot < $slots; $slot++) {
            $lock = Cache::lock("house:{$connection->id}:slot:{$slot}", $ttl);

            if ($lock->get()) {
                return $lock;
            }
        }

        throw HouseDatabaseBusy::for($connection);
    }

    private function connect(DbConnection $connection): ConnectionInterface
    {
        $config = $this->config($connection);
        // Keyed by the settings: an edited connection opens a new one; the old one is closed.
        $name = 'house_'.$connection->id.'_'.substr(hash('sha256', (string) json_encode($config)), 0, 16);
        $previous = self::$opened[$connection->id] ?? null;

        if ($previous !== null && $previous !== $name) {
            DB::purge($previous);
            config()->set("database.connections.{$previous}", null);
        }

        config()->set("database.connections.{$name}", $config);
        self::$opened[$connection->id] = $name;

        return DB::connection($name);
    }

    private function cacheKey(DbConnection $connection, string $what): string
    {
        return 'house:'.$connection->id.':'.$connection->updated_at?->format('U.u').':'.$what;
    }

    /**
     * @return array<string, mixed>
     */
    private function config(DbConnection $connection): array
    {
        $timeout = (int) config('promobuilder.house_data.query_timeout_seconds');

        return match ($connection->driver) {
            DbDriver::Sqlsrv => [
                'driver' => 'sqlsrv',
                'host' => $connection->host,
                'port' => $connection->port ?? 1433,
                'database' => $connection->database,
                'username' => $connection->username,
                'password' => $connection->password,
                'charset' => 'utf8',
                'prefix' => '',
                'encrypt' => $connection->encrypt ? 'yes' : 'no',
                'trust_server_certificate' => $connection->trust_server_certificate,
                // ApplicationIntent=ReadOnly: routes to a readable secondary when there is one.
                'readonly' => true,
                'login_timeout' => 5,
                'options' => [PDO::SQLSRV_ATTR_QUERY_TIMEOUT => $timeout, PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE => true],
            ],
            DbDriver::Sqlite => app()->environment('local', 'testing') ? [
                'driver' => 'sqlite',
                'database' => $connection->database,
                'prefix' => '',
                'foreign_key_constraints' => false,
            ] : throw HouseDatabaseUnavailable::driverNotAllowed($connection),
        };
    }
}
