<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Type of an exposed dataset column or a named query parameter, as the SDK and the agent see it.
 */
enum ColumnType: string
{
    case String = 'string';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Date = 'date';
    case DateTime = 'datetime';

    public function label(): string
    {
        return match ($this) {
            self::String => 'Texto',
            self::Integer => 'Inteiro',
            self::Decimal => 'Decimal',
            self::Boolean => 'Sim/Não',
            self::Date => 'Data',
            self::DateTime => 'Data e hora',
        };
    }

    public function typescript(): string
    {
        return match ($this) {
            self::Integer, self::Decimal => 'number',
            self::Boolean => 'boolean',
            default => 'string',
        };
    }

    /**
     * Maps a SQL Server / SQLite column type name to the closest exposed type. Null for types an app
     * cannot use as JSON (binary, spatial, rowversion...).
     */
    public static function fromSqlType(string $sqlType): ?self
    {
        $type = strtolower(preg_replace('/\(.*$/', '', trim($sqlType)) ?? '');

        return match (true) {
            in_array($type, ['binary', 'varbinary', 'image', 'blob', 'geography', 'geometry', 'hierarchyid', 'sql_variant', 'rowversion', 'timestamp', 'xml'], true) => null,
            in_array($type, ['int', 'integer', 'bigint', 'smallint', 'tinyint'], true) => self::Integer,
            in_array($type, ['decimal', 'numeric', 'money', 'smallmoney', 'float', 'real', 'double'], true) => self::Decimal,
            $type === 'bit' || $type === 'boolean' => self::Boolean,
            $type === 'date' => self::Date,
            in_array($type, ['datetime', 'datetime2', 'smalldatetime', 'datetimeoffset'], true) => self::DateTime,
            default => self::String,
        };
    }
}
