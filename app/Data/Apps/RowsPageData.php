<?php

declare(strict_types=1);

namespace App\Data\Apps;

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
