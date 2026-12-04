<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Database\Query\Builder;

/**
 * The operators of a where filter, {column: {operator: value}}, on both filter paths: the app's own
 * tables (SDK db.table().list(), the Banco panel and its CSV export) and the house datasets (SDK
 * api.dataset().list()). The SDK's TypeScript `Operator` union lists the same values
 * (resources/project-template/src/lib/promobuilder.ts; checked by a test).
 *
 * The two paths do not mean exactly the same thing by every operator, and that is on purpose:
 * - `ne` keeps NULL rows on app tables (SQLite "x <> v" alone drops them, which surprised apps
 *   filtering optional columns) and drops them on datasets (plain SQL, the same on SQL Server).
 * - `contains`/`startsWith` use SQLite LIKE on app tables (case-insensitive for ASCII only) and
 *   lower() on both sides on datasets, so SQL Server and SQLite agree.
 * - `isNull` exists only on app tables.
 */
enum FilterOperator: string
{
    case Eq = 'eq';
    case Ne = 'ne';
    case Gt = 'gt';
    case Gte = 'gte';
    case Lt = 'lt';
    case Lte = 'lte';
    case In = 'in';
    case Contains = 'contains';
    case StartsWith = 'startsWith';
    case IsNull = 'isNull';

    public const int MAX_IN_VALUES = 500;

    /**
     * @return list<self>
     */
    public static function forAppTables(): array
    {
        return self::cases();
    }

    /**
     * @return list<self>
     */
    public static function forDatasets(): array
    {
        return array_values(array_filter(self::cases(), fn (self $operator): bool => $operator->appliesToDatasets()));
    }

    public function appliesToDatasets(): bool
    {
        return $this !== self::IsNull;
    }

    /**
     * How the operator reads in the Banco panel, in the picker and on the filter chips.
     */
    public function label(): string
    {
        return match ($this) {
            self::Eq => 'igual a',
            self::Ne => 'diferente de',
            self::Gt => 'maior que',
            self::Gte => 'maior ou igual a',
            self::Lt => 'menor que',
            self::Lte => 'menor ou igual a',
            self::Contains => 'contém',
            self::StartsWith => 'começa com',
            self::In => 'um destes (vírgula)',
            self::IsNull => 'está vazio (sim/não)',
        };
    }

    /**
     * Whether $value is a valid operand (JSON-decoded) for this operator.
     */
    public function accepts(mixed $value): bool
    {
        return match ($this) {
            self::In => is_array($value) && array_is_list($value) && $value !== [] && count($value) <= self::MAX_IN_VALUES
                && array_filter($value, fn (mixed $item): bool => ! is_scalar($item)) === [],
            self::IsNull => is_bool($value),
            self::Eq, self::Ne => is_scalar($value) || $value === null,
            default => is_scalar($value),
        };
    }

    /**
     * The operand typed into the Banco panel's filter box, as the filter carries it.
     */
    public function fromPanelText(string $text): mixed
    {
        return match ($this) {
            self::In => array_map('trim', explode(',', $text)),
            self::IsNull => ! in_array(mb_strtolower(trim($text)), ['0', 'false', 'não', 'nao'], true),
            default => $text,
        };
    }

    /**
     * SQLite condition on an app table, with its bindings. $quoted is the quoted column name.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public function appTableSql(string $quoted, mixed $value): array
    {
        $value = is_bool($value) ? (int) $value : $value;

        return match ($this) {
            self::Eq => $value === null ? ["{$quoted} IS NULL", []] : ["{$quoted} = ?", [$value]],
            self::Ne => $value === null ? ["{$quoted} IS NOT NULL", []] : ["({$quoted} <> ? OR {$quoted} IS NULL)", [$value]],
            self::Gt => ["{$quoted} > ?", [$value]],
            self::Gte => ["{$quoted} >= ?", [$value]],
            self::Lt => ["{$quoted} < ?", [$value]],
            self::Lte => ["{$quoted} <= ?", [$value]],
            self::In => ["{$quoted} IN (".implode(', ', array_fill(0, count((array) $value), '?')).')',
                array_map(fn (mixed $item): mixed => is_bool($item) ? (int) $item : $item, array_values((array) $value))],
            self::Contains => ["{$quoted} LIKE ? ESCAPE '\\'", ['%'.self::escapeSqliteLike((string) $value).'%']],
            self::StartsWith => ["{$quoted} LIKE ? ESCAPE '\\'", [self::escapeSqliteLike((string) $value).'%']],
            self::IsNull => [$quoted.($value ? ' IS NULL' : ' IS NOT NULL'), []],
        };
    }

    /**
     * Adds the condition to a query on a house dataset (SQL Server, or SQLite in dev and tests).
     */
    public function applyToDataset(Builder $query, string $column, mixed $value): void
    {
        $like = 'lower('.$query->getGrammar()->wrap($column).") like ? escape '!'";

        match ($this) {
            self::Eq => $value === null ? $query->whereNull($column) : $query->where($column, '=', $value),
            self::Ne => $value === null ? $query->whereNotNull($column) : $query->where($column, '<>', $value),
            self::Gt => $query->where($column, '>', $value),
            self::Gte => $query->where($column, '>=', $value),
            self::Lt => $query->where($column, '<', $value),
            self::Lte => $query->where($column, '<=', $value),
            // Same case rule on both engines: lower() on both sides (.ai/rules/database.md).
            self::Contains => $query->whereRaw($like, ['%'.self::escapeDatasetLike(mb_strtolower((string) $value)).'%']),
            self::StartsWith => $query->whereRaw($like, [self::escapeDatasetLike(mb_strtolower((string) $value)).'%']),
            self::In => $query->whereIn($column, (array) $value),
            self::IsNull => $value ? $query->whereNull($column) : $query->whereNotNull($column),
        };
    }

    private static function escapeSqliteLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private static function escapeDatasetLike(string $value): string
    {
        // "[" is a wildcard on SQL Server only; an explicit ESCAPE character works on both engines.
        return str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $value);
    }
}
