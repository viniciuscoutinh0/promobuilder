<?php

declare(strict_types=1);

namespace App\Data\Apps;

/**
 * One page of a list() call of the SDK, on an app table or a dataset. Typed as `ListPage` in the
 * template's src/lib/promobuilder.ts.
 */
final readonly class RowsPageData
{
    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(
        public array $rows,
        public int $page,
        public int $perPage,
        public bool $hasMore,
    ) {}

    /**
     * $rows holds up to one row more than the page: the extra row only tells that another page exists.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function fromOneExtraRow(array $rows, int $page, int $perPage): self
    {
        return new self(array_slice($rows, 0, $perPage), $page, $perPage, count($rows) > $perPage);
    }

    /**
     * @return array{data: list<array<string, mixed>>, page: int, perPage: int, hasMore: bool}
     */
    public function toArray(): array
    {
        return ['data' => $this->rows, 'page' => $this->page, 'perPage' => $this->perPage, 'hasMore' => $this->hasMore];
    }
}
