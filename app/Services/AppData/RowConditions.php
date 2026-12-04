<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Enums\FilterOperator;

/**
 * Column names must already be checked against the table's schema.
 */
final class RowConditions
{
    /**
     * @param  array<string, mixed>  $where
     * @return array{0: list<string>, 1: list<mixed>}
     */
    public static function build(array $where): array
    {
        $conditions = [];
        $bindings = [];

        foreach ($where as $column => $condition) {
            $quoted = AppSchemaRules::quote((string) $column);

            foreach (is_array($condition) ? $condition : [FilterOperator::Eq->value => $condition] as $operator => $value) {
                [$sql, $values] = FilterOperator::from((string) $operator)->appTableSql($quoted, $value);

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
}
