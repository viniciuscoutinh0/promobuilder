<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps\Concerns;

use App\Rules\WhereFilter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The query string of a row listing (where, select, orderBy, order, page, perPage), shared by the
 * gateway's listings and the CSV export of the "Banco" panel.
 */
trait ValidatesListing
{
    /**
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    private function listingRules(array $columns, WhereFilter $where, int $maxPageSize): array
    {
        return [
            'where' => ['nullable', 'bail', 'string', 'json', 'max:20000', $where],
            'orderBy' => ['nullable', 'string', Rule::in($columns)],
            'order' => ['nullable', 'in:asc,desc'],
            // Deep OFFSET pages get expensive on large tables: narrow with where instead.
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:'.$maxPageSize],
        ];
    }

    /**
     * @return array{where: array<string, mixed>, orderBy?: string, direction?: string, page?: int, perPage?: int}
     */
    private function listing(): array
    {
        /** @var array<string, mixed> $where */
        $where = $this->filled('where') ? json_decode((string) $this->validated('where'), true) : [];

        return ['where' => $where, ...array_filter([
            'orderBy' => $this->validated('orderBy'),
            'direction' => $this->validated('order'),
            'page' => $this->validated('page') === null ? null : (int) $this->validated('page'),
            'perPage' => $this->validated('perPage') === null ? null : (int) $this->validated('perPage'),
        ], fn (mixed $value): bool => $value !== null)];
    }

    /**
     * select: comma-separated columns to return, all when empty.
     *
     * @return array<string, mixed>
     */
    private function selectRules(): array
    {
        return ['select' => ['nullable', 'string', 'max:2000']];
    }

    /**
     * @param  list<string>  $columns
     */
    private function rejectUnknownSelected(Validator $validator, array $columns): void
    {
        $unknown = array_diff($this->selected(), $columns);

        if ($unknown !== []) {
            $validator->errors()->add('select', 'Unknown columns in select: '.implode(', ', $unknown).'.');
        }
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
}
