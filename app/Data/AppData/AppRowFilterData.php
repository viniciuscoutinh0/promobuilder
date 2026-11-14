<?php

declare(strict_types=1);

namespace App\Data\AppData;

/**
 * list() of the SDK's table API, already validated against the table's columns.
 */
final readonly class AppRowFilterData
{
    public const array OPERATORS = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'in', 'contains', 'startsWith', 'isNull'];

    /**
     * @param  array<string, mixed>  $where  column => value (equality) or {operator: value}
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
}
