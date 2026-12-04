<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\FilterOperator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A where filter sent as JSON: {column: value} (equality) or {column: {operator: value}}, on known
 * columns, with operators of the filter path and operands they accept. The messages are read by the
 * app's developer (the agent), in English.
 */
final readonly class WhereFilter implements ValidationRule
{
    /**
     * @param  list<string>  $columns
     * @param  list<FilterOperator>  $operators
     */
    private function __construct(
        private array $columns,
        private array $operators,
        private string $unknownColumn,
    ) {}

    /**
     * @param  list<string>  $columns
     */
    public static function forAppTable(array $columns): self
    {
        return new self($columns, FilterOperator::forAppTables(), 'Column "%s" does not exist in this table.');
    }

    /**
     * @param  list<string>  $columns
     */
    public static function forDataset(array $columns): self
    {
        return new self($columns, FilterOperator::forDatasets(), 'Column "%s" is not exposed by this dataset.');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = $this->problem(is_string($value) ? json_decode($value, true) : $value);

        if ($problem !== null) {
            $fail($problem);
        }
    }

    /**
     * What is wrong with a decoded filter, or null when it is valid.
     */
    public function problem(mixed $where): ?string
    {
        if (! is_array($where) || ($where !== [] && array_is_list($where))) {
            return 'where must be a JSON object of column: value or column: {operator: value}.';
        }

        foreach ($where as $column => $condition) {
            if (! in_array($column, $this->columns, true)) {
                return sprintf($this->unknownColumn, $column);
            }

            if (! is_array($condition)) {
                continue;
            }

            if ($condition === [] || array_is_list($condition)) {
                return "Filter of \"{$column}\" must be a value or {operator: value}.";
            }

            foreach ($condition as $name => $operand) {
                $operator = FilterOperator::tryFrom((string) $name);

                if ($operator === null || ! in_array($operator, $this->operators, true)) {
                    return "Unknown operator \"{$name}\". Use: ".implode(', ', array_map(fn (FilterOperator $known): string => $known->value, $this->operators)).'.';
                }

                if (! $operator->accepts($operand)) {
                    return "Invalid value for \"{$column}\" {$name}.";
                }
            }
        }

        return null;
    }
}
