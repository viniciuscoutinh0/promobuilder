<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Exceptions\AppData\InvalidAppSql;
use PDO;
use PDOException;

/**
 * Checks db/queries against the app's schema at build time: one read statement that prepares
 * cleanly and reads only app tables. Per-user isolation is not checked here but enforced when the
 * query runs (AppTableStore::query shadows per-user tables with views filtered by the caller).
 */
final readonly class AppQueryCompiler
{
    public const string FILE_PATTERN = '/^([a-z][a-z0-9_]{0,62})\.sql\z/';

    /** Parameter the gateway fills with the signed-in user's id. */
    public const string CURRENT_USER = 'current_user';

    /**
     * @param  array<string, string>  $files  name.sql => SQL
     * @return array<string, array{sql: string, params: list<string>}> name => query
     */
    public function compile(PDO $db, array $files): array
    {
        ksort($files, SORT_STRING);
        $queries = [];

        foreach ($files as $file => $sql) {
            if (preg_match(self::FILE_PATTERN, $file, $matches) !== 1) {
                throw InvalidAppSql::because("Invalid query file name \"{$file}\": use snake_case, like pedidos_por_cliente.sql.");
            }

            try {
                $statement = SqlStatements::readQuery($sql);
                $tables = $this->tablesRead($db, $statement);
            } catch (InvalidAppSql $exception) {
                throw InvalidAppSql::because("db/queries/{$file}: {$exception->getMessage()}");
            }

            $parameters = SqlStatements::parameters($statement);

            foreach ($tables as $table) {
                if (str_starts_with($table, '_') || str_starts_with($table, 'sqlite_')) {
                    throw InvalidAppSql::because("db/queries/{$file} reads \"{$table}\", which belongs to the platform.");
                }
            }

            $queries[$matches[1]] = [
                'sql' => $statement,
                'params' => array_values(array_diff($parameters, [self::CURRENT_USER])),
            ];
        }

        return $queries;
    }

    /**
     * Tables the statement opens, from its bytecode: views and CTEs are resolved by SQLite itself.
     *
     * @return list<string>
     */
    private function tablesRead(PDO $db, string $statement): array
    {
        $db->exec('PRAGMA query_only = ON');

        try {
            $program = $db->query('EXPLAIN '.$statement)->fetchAll();
        } catch (PDOException $exception) {
            throw InvalidAppSql::because((string) preg_replace('/^SQLSTATE\[\w+\]: [^:]+: \d+ /', '', $exception->getMessage()));
        } finally {
            $db->exec('PRAGMA query_only = OFF');
        }

        $writes = array_filter($program, fn (array $op): bool => in_array($op['opcode'], ['OpenWrite', 'VDestroy', 'VUpdate'], true));

        if ($writes !== []) {
            throw InvalidAppSql::because('A query may only read data.');
        }

        $rootPages = array_map(fn (array $op): int => (int) $op['p2'], array_filter($program, fn (array $op): bool => $op['opcode'] === 'OpenRead'));

        if ($rootPages === []) {
            return [];
        }

        $byRootPage = $db->query('SELECT rootpage, tbl_name FROM sqlite_schema WHERE rootpage > 0')->fetchAll(PDO::FETCH_KEY_PAIR);

        return array_values(array_unique(array_filter(array_map(fn (int $page): ?string => $byRootPage[$page] ?? null, $rootPages))));
    }
}
