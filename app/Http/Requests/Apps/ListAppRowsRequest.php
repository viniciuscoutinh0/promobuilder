<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\AppData\AppRowFilterData;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppTableData;
use App\Services\AppData\AppTableStore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * db.table(name).list(...): filters, ordering and columns are checked against the table's schema.
 */
final class ListAppRowsRequest extends FormRequest
{
    private const int MAX_IN_VALUES = 500;

    private ?AppTableData $table = null;

    /** @var list<string> */
    private array $columns = [];

    public function authorize(AppTableStore $store): bool
    {
        /** @var AppContextData $context */
        $context = $this->attributes->get(AppContextData::class);
        $this->table = $context->table((string) $this->route('table'));
        $this->columns = $store->schemaOf($this->table)->columnNames();

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'where' => ['nullable', 'string', 'json', 'max:20000'],
            'select' => ['nullable', 'string', 'max:2000'],
            'orderBy' => ['nullable', 'string', Rule::in($this->columns)],
            'order' => ['nullable', 'in:asc,desc'],
            // Deep OFFSET pages get expensive: narrow with where instead.
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:'.config('promobuilder.app_databases.max_page_size')],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->has('where') && $this->filled('where')) {
                    $error = $this->whereError(json_decode((string) $this->input('where'), true));

                    if ($error !== null) {
                        $validator->errors()->add('where', $error);
                    }
                }

                $unknown = array_diff($this->selected(), $this->columns);

                if ($unknown !== []) {
                    $validator->errors()->add('select', 'Unknown columns in select: '.implode(', ', $unknown).'.');
                }
            },
        ];
    }

    public function table(): AppTableData
    {
        /** @var AppTableData */
        return $this->table;
    }

    public function filter(): AppRowFilterData
    {
        /** @var array<string, mixed> $where */
        $where = $this->filled('where') ? json_decode((string) $this->validated('where'), true) : [];

        return new AppRowFilterData(
            where: $where,
            select: $this->selected(),
            orderBy: $this->validated('orderBy') ?? 'id',
            direction: $this->validated('order') ?? 'asc',
            page: (int) ($this->validated('page') ?? 1),
            perPage: (int) ($this->validated('perPage') ?? 50),
        );
    }

    /**
     * @return list<string>
     */
    private function selected(): array
    {
        $select = $this->input('select');

        return is_string($select) && $select !== ''
            ? array_values(array_unique(array_map('trim', explode(',', $select))))
            : [];
    }

    private function whereError(mixed $where): ?string
    {
        if (! is_array($where) || ($where !== [] && array_is_list($where))) {
            return 'where must be a JSON object of column: value or column: {operator: value}.';
        }

        foreach ($where as $column => $condition) {
            if (! in_array($column, $this->columns, true)) {
                return "Column \"{$column}\" does not exist in this table.";
            }

            if (! is_array($condition)) {
                continue;
            }

            if ($condition === [] || array_is_list($condition)) {
                return "Filter of \"{$column}\" must be a value or {operator: value}.";
            }

            foreach ($condition as $operator => $value) {
                if (! in_array($operator, AppRowFilterData::OPERATORS, true)) {
                    return "Unknown operator \"{$operator}\". Use: ".implode(', ', AppRowFilterData::OPERATORS).'.';
                }

                $valid = match ($operator) {
                    'in' => is_array($value) && array_is_list($value) && $value !== [] && count($value) <= self::MAX_IN_VALUES
                        && array_filter($value, fn (mixed $item): bool => ! is_scalar($item)) === [],
                    'isNull' => is_bool($value),
                    'eq', 'ne' => is_scalar($value) || $value === null,
                    default => is_scalar($value),
                };

                if (! $valid) {
                    return "Invalid value for \"{$column}\" {$operator}.";
                }
            }
        }

        return null;
    }
}
