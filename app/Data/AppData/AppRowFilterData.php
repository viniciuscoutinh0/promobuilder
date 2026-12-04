<?php

declare(strict_types=1);

namespace App\Data\AppData;

final readonly class AppRowFilterData
{
    /**
     * @param  array<string, mixed>  $where
     * @param  list<string>  $select  Columns to return; empty for all.
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(
        public array $where = [],
        public array $select = [],
        public string $orderBy = 'id',
        public string $direction = 'asc',
        public int $page = 1,
        public int $perPage = 50,
    ) {}

    /**
     * Rows before the page.
     */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
