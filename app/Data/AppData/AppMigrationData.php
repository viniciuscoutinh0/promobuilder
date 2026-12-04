<?php

declare(strict_types=1);

namespace App\Data\AppData;

use App\Exceptions\AppData\InvalidAppSql;
use App\Services\AppData\SqlStatements;
use App\Services\Builder\BuilderContract;

final readonly class AppMigrationData
{
    public const string NAME_PATTERN = '/^[0-9]{3,}_[a-z0-9_]{1,80}\.sql\z/';

    /**
     * @param  list<MigrationStatementData>  $statements
     */
    public function __construct(
        public string $name,
        public string $sql,
        public string $hash,
        public array $statements,
    ) {}

    /**
     * The path of the migration that runs after every one among $paths, named after $slug.
     *
     * @param  list<string>  $paths  Project file paths; those outside the migrations folder are ignored.
     */
    public static function nextPath(array $paths, string $slug): string
    {
        $directory = BuilderContract::migrationsDirectory();
        $numbers = [0];
        foreach ($paths as $path) {
            if (dirname($path) === $directory && preg_match(self::NAME_PATTERN, basename($path)) === 1) {
                $numbers[] = (int) basename($path);
            }
        }

        return sprintf('%s/%03d_%s.sql', $directory, max($numbers) + 1, $slug);
    }

    public static function fromFile(string $name, string $sql): self
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw InvalidAppSql::because("Invalid migration file name \"{$name}\": use a number and snake_case, like 001_create_tasks.sql.");
        }

        try {
            $statements = array_map(SqlStatements::classifyMigration(...), SqlStatements::split($sql));
        } catch (InvalidAppSql $exception) {
            throw InvalidAppSql::because(self::path($name).": {$exception->getMessage()}");
        }

        if ($statements === []) {
            throw InvalidAppSql::because(self::path($name).' has no statements.');
        }

        return new self($name, $sql, hash('sha256', $sql), $statements);
    }

    /**
     * @param  array<string, string>  $files  name => SQL
     * @return list<self>
     */
    public static function fromFiles(array $files): array
    {
        ksort($files, SORT_STRING);

        return array_values(array_map(self::fromFile(...), array_keys($files), $files));
    }

    /**
     * @param  list<array{name: string, sql: string}>  $stored
     * @return list<self>
     */
    public static function fromStored(array $stored): array
    {
        return self::fromFiles(array_column($stored, 'sql', 'name'));
    }

    /**
     * The migration's file in the project, for messages the agent reads.
     */
    public static function path(string $name): string
    {
        return BuilderContract::migrationsDirectory().'/'.$name;
    }

    /**
     * @return array{name: string, sql: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'sql' => $this->sql];
    }
}
