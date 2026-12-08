<?php

declare(strict_types=1);

namespace App\Services\AppData;

final class AppSchemaRules
{
    public const string NAME = '[a-z][a-z0-9_]{0,62}';

    public const string NAME_PATTERN = '/^'.self::NAME.'\z/';

    /**
     * @var array<string, string> name => required type
     */
    public const array SYSTEM_COLUMNS = ['id' => 'INTEGER', 'owner_id' => 'INTEGER', 'created_at' => 'TEXT', 'updated_at' => 'TEXT'];

    /** Who changed the row last: kept by the platform in the tables a role manages, which must have it (ADR 0013). */
    public const string UPDATED_BY = 'updated_by';

    public const string MIGRATIONS_TABLE = '_migrations';

    public static function isValidName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    public static function isReserved(string $name): bool
    {
        return str_starts_with($name, '_') || self::isSqliteName($name);
    }

    public static function isSqliteName(string $name): bool
    {
        return str_starts_with(strtolower($name), 'sqlite_');
    }

    public static function isSystemColumn(string $column): bool
    {
        return array_key_exists($column, self::SYSTEM_COLUMNS);
    }

    /**
     * A column the platform may fill: the system ones, and updated_by in managed tables. Table rules
     * never name one.
     */
    public static function isPlatformColumn(string $column): bool
    {
        return self::isSystemColumn($column) || $column === self::UPDATED_BY;
    }

    /**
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
