<?php

declare(strict_types=1);

namespace App\Services\AppData;

/**
 * SQL for a validated where filter of an app table (the SDK's list() and the "Banco" panel):
 * column => value (equality) or column => {operator: value}. Column names must already be checked
 * against the table's schema; values are always bound.
 */
final class RowConditions
{
    /**
     * @param  array<string, mixed>  $where
     * @return array{0: list<string>, 1: list<mixed>} SQL conditions (joined with AND) and their bindings.
     */
    public static function build(array $where): array
    {
        $conditions = [];
        $bindings = [];

        foreach ($where as $column => $condition) {
            $quoted = self::quote((string) $column);

            foreach (is_array($condition) ? $condition : ['eq' => $condition] as $operator => $value) {
                $value = is_bool($value) ? (int) $value : $value;

                if (($operator === 'eq' || $operator === 'ne') && $value === null) {
                    $conditions[] = $quoted.($operator === 'eq' ? ' IS NULL' : ' IS NOT NULL');

                    continue;
                }

                [$sql, $values] = match ($operator) {
                    'eq' => ["{$quoted} = ?", [$value]],
                    'ne' => ["({$quoted} <> ? OR {$quoted} IS NULL)", [$value]],
                    'gt' => ["{$quoted} > ?", [$value]],
                    'gte' => ["{$quoted} >= ?", [$value]],
                    'lt' => ["{$quoted} < ?", [$value]],
                    'lte' => ["{$quoted} <= ?", [$value]],
                    'in' => ["{$quoted} IN (".implode(', ', array_fill(0, count((array) $value), '?')).')', array_map(fn (mixed $item): mixed => is_bool($item) ? (int) $item : $item, (array) $value)],
                    'contains' => ["{$quoted} LIKE ? ESCAPE '\\'", ['%'.self::escapeLike((string) $value).'%']],
                    'startsWith' => ["{$quoted} LIKE ? ESCAPE '\\'", [self::escapeLike((string) $value).'%']],
                    'isNull' => [$quoted.($value ? ' IS NULL' : ' IS NOT NULL'), []],
                };

                $conditions[] = $sql;
                array_push($bindings, ...$values);
            }
        }

        return [$conditions, $bindings];
    }

    /**
     * @param  list<string>  $conditions
     */
    public static function where(array $conditions): string
    {
        return $conditions === [] ? '' : ' WHERE '.implode(' AND ', $conditions);
    }

    public static function quote(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
