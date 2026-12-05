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
     * The filter in a link's query string (the CSV export of the "Banco" panel, read back by
     * ExportAppTableRequest); the page is left out.
     *
     * @return array{where: string, select: string, orderBy: string, order: 'asc'|'desc'}
     */
    public function toQuery(): array
    {
        return [
            'where' => (string) json_encode((object) $this->where, JSON_UNESCAPED_UNICODE),
            'select' => implode(',', $this->select),
            'orderBy' => $this->orderBy,
            'order' => $this->direction,
        ];
    }

    /**
     * Rows before the page.
     */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
