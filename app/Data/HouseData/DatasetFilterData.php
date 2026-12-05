<?php

declare(strict_types=1);

namespace App\Data\HouseData;

final readonly class DatasetFilterData
{
    /**
     * @param  array<string, scalar|null|array<string, scalar|null|list<scalar>>>  $where  Column => value
     *                                                                                     (equality) or {operator: value}, operators of FilterOperator::forDatasets().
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
