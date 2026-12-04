<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps\Concerns;

use App\Rules\WhereFilter;
use Illuminate\Validation\Rule;

/**
 * The query string of a list() call of the SDK, the same on app tables and datasets:
 * where (JSON), orderBy, order, page and perPage.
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
     * The validated listing as named arguments of a filter DTO; what was not sent is left out, so
     * the DTO's defaults apply.
     *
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
}
