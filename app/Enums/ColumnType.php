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

    /**
     * Validation of a named query parameter of this type, as the app sends it.
     *
     * @return list<string>
     */
    public function validationRules(): array
    {
        return match ($this) {
            self::Integer => ['integer'],
            self::Decimal => ['numeric'],
            self::Boolean => ['boolean'],
            self::Date => ['date_format:Y-m-d'],
            self::DateTime => ['date'],
            self::String => ['string', 'max:4000'],
        };
    }

    /**
     * A validated parameter value, typed for the database.
     */
    public function fromInput(mixed $value): mixed
    {
        return $value === null ? null : match ($this) {
            self::Integer => (int) $value,
            self::Decimal => (float) $value,
            self::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => (string) $value,
        };
    }

    /**
     * A value read from a house database, typed for JSON (SQL Server sends decimals as strings).
     */
    public function fromDatabase(mixed $value): mixed
    {
        return $value === null ? null : match ($this) {
            self::Integer => (int) $value,
            self::Decimal => (float) $value,
            self::Boolean => (bool) $value,
            default => mb_convert_encoding((string) $value, 'UTF-8', 'UTF-8'),
        };
    }

    /**
     * The T-SQL type a parameter of this type is declared with when SQL Server describes a query.
     */
    public function sqlServerDeclaration(): string
    {
        return match ($this) {
            self::Integer => 'bigint',
            self::Decimal => 'decimal(38, 10)',
            self::Boolean => 'bit',
            self::Date => 'date',
            self::DateTime => 'datetime2',
            self::String => 'nvarchar(4000)',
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
