<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\Apps\AppContextData;
use App\Data\HouseData\DatasetFilterData;
use App\Exceptions\Apps\AppDataNotGranted;
use App\Models\Dataset;
use App\Queries\HouseData\GrantedSourceQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * api.dataset(name).list(...): the dataset is resolved first, because the valid filters and
 * orderings are its exposed columns.
 */
final class ListDatasetRowsRequest extends FormRequest
{
    private const int MAX_IN_VALUES = 500;

    private ?Dataset $dataset = null;

    public function authorize(GrantedSourceQuery $granted): bool
    {
        /** @var AppContextData $context */
        $context = $this->attributes->get(AppContextData::class);
        $name = (string) $this->route('dataset');

        $this->dataset = $granted->handle($context->project, Dataset::class, $name)
            ?? throw AppDataNotGranted::for('dataset', $name);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'where' => ['nullable', 'string', 'json', 'max:20000'],
            'orderBy' => ['nullable', 'string', Rule::in($this->columns())],
            'order' => ['nullable', 'in:asc,desc'],
            // Deep OFFSET pages get expensive on large tables: narrow with where instead.
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:'.config('promobuilder.house_data.max_page_size')],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('where') || ! $this->filled('where')) {
                    return;
                }

                $error = $this->whereError(json_decode((string) $this->input('where'), true));

                if ($error !== null) {
                    $validator->errors()->add('where', $error);
                }
            },
        ];
    }

    public function dataset(): Dataset
    {
        /** @var Dataset */
        return $this->dataset;
    }

    public function filter(): DatasetFilterData
    {
        /** @var array<string, mixed> $where */
        $where = $this->filled('where') ? json_decode((string) $this->validated('where'), true) : [];

        return new DatasetFilterData(
            where: $where,
            orderBy: $this->validated('orderBy'),
            direction: $this->validated('order') ?? 'asc',
            page: (int) ($this->validated('page') ?? 1),
            perPage: (int) ($this->validated('perPage') ?? 50),
        );
    }

    /**
     * @return list<string>
     */
    private function columns(): array
    {
        return array_column($this->dataset?->columns ?? [], 'name');
    }

    private function whereError(mixed $where): ?string
    {
        if (! is_array($where) || ($where !== [] && array_is_list($where))) {
            return 'where must be a JSON object of column: value or column: {operator: value}.';
        }

        foreach ($where as $column => $condition) {
            if (! in_array($column, $this->columns(), true)) {
                return "Column \"{$column}\" is not exposed by this dataset.";
            }

            if (! is_array($condition)) {
                continue;
            }

            if ($condition === [] || array_is_list($condition)) {
                return "Filter of \"{$column}\" must be a value or {operator: value}.";
            }

            foreach ($condition as $operator => $value) {
                if (! in_array($operator, DatasetFilterData::OPERATORS, true)) {
                    return "Unknown operator \"{$operator}\". Use: ".implode(', ', DatasetFilterData::OPERATORS).'.';
                }

                $valid = $operator === 'in'
                    ? is_array($value) && array_is_list($value) && $value !== [] && count($value) <= self::MAX_IN_VALUES
                        && array_filter($value, fn (mixed $item): bool => ! is_scalar($item)) === []
                    : is_scalar($value) || ($value === null && in_array($operator, ['eq', 'ne'], true));

                if (! $valid) {
                    return "Invalid value for \"{$column}\" {$operator}.";
                }
            }
        }

        return null;
    }
}
