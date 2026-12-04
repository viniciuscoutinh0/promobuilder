<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Enums\AppEnvironment;
use App\Exceptions\AppData\InvalidSnapshot;
use App\Models\Project;
use Illuminate\Support\Facades\File;
use PDO;
use Pdo\Sqlite;
use PDOException;

/**
 * The platform is the only reader and writer of these files; apps reach them through the gateway.
 */
final readonly class AppDatabase
{
    public function __construct(private AppSchema $schema) {}

    public function exists(Project $project, AppEnvironment $environment): bool
    {
        return File::exists($this->path($project, $environment));
    }

    /**
     * Reads and writes; creates the environment's database when it has none yet.
     */
    public function connect(Project $project, AppEnvironment $environment): Sqlite
    {
        $path = $this->path($project, $environment);
        File::ensureDirectoryExists(dirname($path));

        return $this->open($project, $environment, Sqlite::OPEN_READWRITE | Sqlite::OPEN_CREATE);
    }

    /**
     * A connection that cannot write, or null when the environment has no database: reading never
     * creates one.
     */
    public function connectReadOnly(Project $project, AppEnvironment $environment): ?Sqlite
    {
        if (! $this->exists($project, $environment)) {
            return null;
        }

        $db = $this->open($project, $environment, Sqlite::OPEN_READWRITE);
        $db->exec('PRAGMA query_only = ON');

        return $db;
    }

    public function copyTo(Project $project, AppEnvironment $environment, string $target): void
    {
        File::ensureDirectoryExists(dirname($target));
        $partial = $target.'.partial';
        File::delete([$target, $partial]);

        try {
            $this->connect($project, $environment)->prepare('VACUUM INTO ?')->execute([$partial]);
            File::move($partial, $target);
        } finally {
            File::delete($partial);
        }
    }

    /**
     * Replaces the tables inside the live file instead of swapping files, so connections the gateway
     * holds never keep writing into a replaced file.
     *
     * @throws InvalidSnapshot when the snapshot holds an object the platform never creates.
     */
    public function replaceWith(Project $project, AppEnvironment $environment, string $snapshot): void
    {
        $db = $this->connect($project, $environment);

        $this->withoutForeignKeys($db, function () use ($db, $snapshot): void {
            $db->prepare('ATTACH DATABASE ? AS snapshot')->execute([$snapshot]);

            try {
                $db->exec('BEGIN IMMEDIATE');

                foreach ([...array_keys($this->schema->tables($db)), AppSchemaRules::MIGRATIONS_TABLE] as $table) {
                    $db->exec('DROP TABLE IF EXISTS '.AppSchemaRules::quote($table));
                }

                // SQLite's own objects are recreated by SQLite.
                $objects = $db->query("SELECT type, name, sql FROM snapshot.sqlite_schema WHERE sql IS NOT NULL AND type IN ('table', 'index') "
                    ."ORDER BY type = 'index', rowid")->fetchAll();

                foreach ($objects as $object) {
                    $name = (string) $object['name'];

                    if (AppSchemaRules::isSqliteName($name)) {
                        continue;
                    }

                    // Snapshots are copies the platform made of a validated schema; names are checked anyway.
                    if ($name !== AppSchemaRules::MIGRATIONS_TABLE && ! AppSchemaRules::isValidName($name)) {
                        throw InvalidSnapshot::unexpectedObject($name);
                    }

                    $db->exec($object['sql']);

                    if ($object['type'] === 'table') {
                        // Stored columns only: generated ones are computed again by SQLite.
                        $columns = $db->prepare('SELECT name FROM snapshot.pragma_table_xinfo(?) WHERE hidden = 0 ORDER BY cid');
                        $columns->execute([$name]);
                        $list = implode(', ', array_map(AppSchemaRules::quote(...), $columns->fetchAll(PDO::FETCH_COLUMN)));
                        $quoted = AppSchemaRules::quote($name);
                        $db->exec("INSERT INTO main.{$quoted} ({$list}) SELECT {$list} FROM snapshot.{$quoted}");
                    }
                }

                $db->exec('COMMIT');
            } catch (\Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->exec('ROLLBACK');
                }

                throw $exception;
            } finally {
                $db->exec('DETACH DATABASE snapshot');
            }
        });
    }

    /**
     * The pragma cannot change inside a transaction, so $work opens its own.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function withoutForeignKeys(PDO $db, callable $work): mixed
    {
        $db->exec('PRAGMA foreign_keys = OFF');

        try {
            return $work();
        } finally {
            $db->exec('PRAGMA foreign_keys = ON');
        }
    }

    public function compact(PDO $db): void
    {
        try {
            $db->exec('VACUUM');
        } catch (PDOException) {
            // Only an optimization: a database busy with the gateway keeps its size until the next time.
        }
    }

    public function maxMegabytes(Project $project, AppEnvironment $environment): int
    {
        $default = (int) config("promobuilder.app_databases.max_megabytes.{$environment->value}");

        return $environment === AppEnvironment::Production ? ($project->app_db_max_mb ?? $default) : $default;
    }

    public function size(Project $project, AppEnvironment $environment): int
    {
        $path = $this->path($project, $environment);

        return array_sum(array_map(fn (string $file): int => File::exists($file) ? File::size($file) : 0, [$path, "{$path}-wal"]));
    }

    private function path(Project $project, AppEnvironment $environment): string
    {
        return rtrim((string) config('promobuilder.app_databases.path'), '/')."/{$project->public_id}/{$environment->value}.sqlite";
    }

    /**
     * @param  int  $flags  without OPEN_CREATE, a missing file fails instead of being created
     */
    private function open(Project $project, AppEnvironment $environment, int $flags): Sqlite
    {
        $db = new Sqlite('sqlite:'.$this->path($project, $environment), options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            Sqlite::ATTR_OPEN_FLAGS => $flags,
        ]);

        $db->exec('PRAGMA busy_timeout = '.(int) config('promobuilder.app_databases.busy_timeout_ms'));
        $db->exec('PRAGMA journal_mode = WAL');
        $db->exec('PRAGMA foreign_keys = ON');
        // Functions in the schema (defaults, generated columns) may not reach side-effecting SQL functions.
        $db->exec('PRAGMA trusted_schema = OFF');

        // SQLite enforces the size cap itself: writes past it fail with SQLITE_FULL.
        $maxBytes = $this->maxMegabytes($project, $environment) * 1024 * 1024;
        $pageSize = (int) $db->query('PRAGMA page_size')->fetchColumn();
        $db->exec('PRAGMA max_page_count = '.max(1, intdiv($maxBytes, $pageSize)));

        return $db;
    }
}
