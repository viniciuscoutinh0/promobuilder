<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Enums\AppEnvironment;
use App\Models\Project;
use Illuminate\Support\Facades\File;
use PDO;
use Pdo\Sqlite;

/**
 * The SQLite files holding each project's own data, one per environment:
 * {app_databases.path}/{public_id}/{preview|production}.sqlite. The platform is the only reader
 * and writer; apps reach them through the gateway.
 */
final readonly class AppDatabase
{
    public function path(Project $project, AppEnvironment $environment): string
    {
        return rtrim((string) config('promobuilder.app_databases.path'), '/')."/{$project->public_id}/{$environment->value}.sqlite";
    }

    public function exists(Project $project, AppEnvironment $environment): bool
    {
        return File::exists($this->path($project, $environment));
    }

    /**
     * Opens the file, creating it when missing. $readOnly connections refuse every write
     * (PRAGMA query_only): used for the project's queries.
     */
    public function connect(Project $project, AppEnvironment $environment, bool $readOnly = false): Sqlite
    {
        $path = $this->path($project, $environment);
        File::ensureDirectoryExists(dirname($path));

        $db = new Sqlite('sqlite:'.$path, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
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

        if ($readOnly) {
            $db->exec('PRAGMA query_only = ON');
        }

        return $db;
    }

    /**
     * Consistent copy of the database to $target, even while the app writes (VACUUM INTO).
     */
    public function copyTo(Project $project, AppEnvironment $environment, string $target): void
    {
        File::ensureDirectoryExists(dirname($target));
        // Written under a temporary name: a copy that fails halfway never looks like a valid backup.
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
     * Size cap: the platform default, or for production the project's own (raised by an admin).
     */
    public function maxMegabytes(Project $project, AppEnvironment $environment): int
    {
        $default = (int) config("promobuilder.app_databases.max_megabytes.{$environment->value}");

        return $environment === AppEnvironment::Production ? ($project->app_db_max_mb ?? $default) : $default;
    }

    /**
     * Bytes on disk, write-ahead log included.
     */
    public function size(Project $project, AppEnvironment $environment): int
    {
        $path = $this->path($project, $environment);

        return array_sum(array_map(fn (string $file): int => File::exists($file) ? File::size($file) : 0, [$path, "{$path}-wal"]));
    }
}
