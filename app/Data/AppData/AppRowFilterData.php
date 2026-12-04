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
     * The filter in a link's query string (the CSV export of the "Banco" panel); the page is left out.
     *
     * @return array{where: string, columns: string, orderBy: string, order: 'asc'|'desc'}
     */
    public function toQuery(): array
    {
        return [
            'where' => (string) json_encode((object) $this->where, JSON_UNESCAPED_UNICODE),
            'columns' => implode(',', $this->select),
            'orderBy' => $this->orderBy,
            'order' => $this->direction,
        ];
    }

    /**
     * The filter of a link made by toQuery(); null when its "where" is not JSON. Column names are
     * still to be checked against the table.
     *
     * @param  array<string, mixed>  $query
     */
    public static function fromQuery(array $query): ?self
    {
        $where = json_decode(is_string($query['where'] ?? null) ? $query['where'] : '{}', true);

        if (! is_array($where)) {
            return null;
        }

        return new self(
            where: $where,
            select: array_values(array_filter(explode(',', is_string($query['columns'] ?? null) ? $query['columns'] : ''))),
            orderBy: is_string($query['orderBy'] ?? null) ? $query['orderBy'] : 'id',
            direction: ($query['order'] ?? null) === 'desc' ? 'desc' : 'asc',
        );
    }

    /**
     * Rows before the page.
     */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
