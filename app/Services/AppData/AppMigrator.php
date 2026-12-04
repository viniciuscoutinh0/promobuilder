<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\AppData\AppMigrationData;
use App\Exceptions\AppData\InvalidAppSql;
use PDO;
use PDOException;

/**
 * Applies db/migrations to an app's database, forward only. Applied files are recorded in
 * _migrations with their hash; changing one afterwards is refused. Files applied earlier but missing
 * now (a restored or rolled back version) are fine: the schema only moves forward.
 */
final readonly class AppMigrator
{
    public function __construct(private AppSchema $schema) {}

    /**
     * Applies the pending files in one transaction: all of them, or none. $beforeCommit runs inside
     * it, on the migrated schema: whatever it throws undoes the migrations too.
     *
     * @param  list<AppMigrationData>  $migrations
     * @param  (callable(PDO): void)|null  $beforeCommit
     * @return list<string> Names applied now.
     */
    public function migrate(PDO $db, array $migrations, ?callable $beforeCommit = null): array
    {
        return $this->inTransaction($db, function () use ($db, $migrations, $beforeCommit): array {
            $applied = $this->apply($db, $migrations);

            if ($beforeCommit !== null) {
                $beforeCommit($db);
            }

            return $applied;
        });
    }

    /**
     * Drops every app table, forgets every applied file and applies $migrations from scratch, in one
     * transaction: a failure leaves the old data, never an empty database. Foreign keys between app
     * tables must be off (AppDatabase::withoutForeignKeys), or dropping them one by one fails.
     *
     * @param  list<AppMigrationData>  $migrations
     * @return list<string> Names applied.
     */
    public function rebuild(PDO $db, array $migrations): array
    {
        return $this->inTransaction($db, function () use ($db, $migrations): array {
            foreach (array_keys($this->schema->tables($db)) as $table) {
                $db->exec('DROP TABLE '.AppSchemaRules::quote($table));
            }

            $db->exec('DELETE FROM '.AppSchemaRules::MIGRATIONS_TABLE);

            return $this->apply($db, $migrations);
        });
    }

    /**
     * Statements of pending files that remove tables or columns: publishing asks before applying.
     *
     * @param  list<AppMigrationData>  $migrations
     * @return list<string>
     */
    public function pendingDestructive(PDO $db, array $migrations): array
    {
        $this->ensureLedger($db);
        $destructive = [];

        foreach ($this->pending($db, $migrations) as $migration) {
            foreach ($migration->statements as $statement) {
                if ($statement->kind->isDestructive()) {
                    $destructive[] = $statement->sql;
                }
            }
        }

        return $destructive;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function inTransaction(PDO $db, callable $work): mixed
    {
        $this->ensureLedger($db);
        // IMMEDIATE takes the write lock first, so two publishes never apply the same files.
        $db->exec('BEGIN IMMEDIATE');

        try {
            $result = $work();
            $db->exec('COMMIT');

            return $result;
        } catch (\Throwable $exception) {
            // SQLite may already have rolled back (SQLITE_FULL, SQLITE_BUSY): keep the real error.
            if ($db->inTransaction()) {
                $db->exec('ROLLBACK');
            }

            throw $exception;
        }
    }

    /**
     * Runs the pending files and records them, then checks the resulting schema.
     *
     * @param  list<AppMigrationData>  $migrations
     * @return list<string> Names applied.
     */
    private function apply(PDO $db, array $migrations): array
    {
        $pending = $this->pending($db, $migrations);
        $record = $db->prepare('INSERT INTO '.AppSchemaRules::MIGRATIONS_TABLE.' (name, hash, applied_at) VALUES (?, ?, ?)');

        foreach ($pending as $migration) {
            foreach ($migration->statements as $statement) {
                try {
                    $db->exec($statement->sql);
                } catch (PDOException $exception) {
                    throw InvalidAppSql::because("db/migrations/{$migration->name} failed: ".SqliteErrors::message($exception));
                }
            }

            $record->execute([$migration->name, $migration->hash, now()->toIso8601ZuluString()]);
        }

        $this->schema->validate($db);

        return array_map(fn (AppMigrationData $migration): string => $migration->name, $pending);
    }

    private function ensureLedger(PDO $db): void
    {
        $db->exec('CREATE TABLE IF NOT EXISTS '.AppSchemaRules::MIGRATIONS_TABLE.' (name TEXT PRIMARY KEY, hash TEXT NOT NULL, applied_at TEXT NOT NULL) STRICT');
    }

    /**
     * @param  list<AppMigrationData>  $migrations
     * @return list<AppMigrationData>
     */
    private function pending(PDO $db, array $migrations): array
    {
        /** @var array<string, string> $applied */
        $applied = $db->query('SELECT name, hash FROM '.AppSchemaRules::MIGRATIONS_TABLE)->fetchAll(PDO::FETCH_KEY_PAIR);
        $pending = [];

        foreach ($migrations as $migration) {
            $hash = $applied[$migration->name] ?? null;

            if ($hash === null) {
                $pending[] = $migration;
            } elseif (! hash_equals($hash, $migration->hash)) {
                throw InvalidAppSql::because("db/migrations/{$migration->name} was changed after it was applied. "
                    .'Restore its original contents and put the change in a new migration file.');
            }
        }

        return $pending;
    }
}
