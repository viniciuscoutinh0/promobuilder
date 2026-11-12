<?php

declare(strict_types=1);

namespace App\Data\Apps;

final readonly class AppRecordFilterData
{
    /**
     * @param  array<string, string|int|float|bool|null>  $where  Field equality, all must match.
     * @param  'createdAt'|'updatedAt'  $orderBy
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(
        public array $where = [],
        public string $orderBy = 'createdAt',
        public string $direction = 'desc',
        public int $page = 1,
        public int $perPage = 50,
    ) {}
}
