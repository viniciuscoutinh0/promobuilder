<?php

declare(strict_types=1);

namespace App\Data\HouseData;

final readonly class DatasetFilterData
{
    public const array OPERATORS = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'contains', 'startsWith', 'in'];

    /**
     * @param  array<string, scalar|null|array<string, scalar|null|list<scalar>>>  $where  Column => value
     *                                                                                     (equality) or {operator: value}.
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(
        public array $where = [],
        public ?string $orderBy = null,
        public string $direction = 'asc',
        public int $page = 1,
        public int $perPage = 50,
    ) {}
}
