<?php

declare(strict_types=1);

namespace App\Services\AppData;

/**
 * The naming rules of an app's SQLite database, in one place: what a table or column may be called,
 * which names belong to the platform or to SQLite, which columns the platform fills, and how a name
 * is quoted in SQL. The manifest, the migration and query checks, the gateway, the Banco panel,
 * the spreadsheet import and the routes all follow these.
 */
final class AppSchemaRules
{
    /** A table or column name (and a db/queries file name), unanchored: for route patterns. */
    public const string NAME = '[a-z][a-z0-9_]{0,62}';

    public const string NAME_PATTERN = '/^'.self::NAME.'\z/';

    /**
     * Columns the gateway fills: every table has them.
     *
     * @var array<string, string> name => required type
     */
    public const array SYSTEM_COLUMNS = ['id' => 'INTEGER', 'owner_id' => 'INTEGER', 'created_at' => 'TEXT', 'updated_at' => 'TEXT'];

    /** The platform's ledger of applied db/migrations files, inside each app database. */
    public const string MIGRATIONS_TABLE = '_migrations';

    public static function isValidName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /**
     * Names the app can never own: the platform's ("_...") and SQLite's ("sqlite_...").
     */
    public static function isReserved(string $name): bool
    {
        return str_starts_with($name, '_') || self::isSqliteName($name);
    }

    /**
     * SQLite's own objects (sqlite_schema, sqlite_sequence, sqlite_autoindex_...).
     */
    public static function isSqliteName(string $name): bool
    {
        return str_starts_with(strtolower($name), 'sqlite_');
    }

    public static function isSystemColumn(string $column): bool
    {
        return array_key_exists($column, self::SYSTEM_COLUMNS);
    }

    /**
     * The columns an app (or a person in the Banco panel) may write: all but the platform's.
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function editableColumns(array $columns): array
    {
        return array_values(array_filter($columns, fn (string $column): bool => ! self::isSystemColumn($column)));
    }

    public static function quote(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }
}
