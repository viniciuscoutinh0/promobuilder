<?php

declare(strict_types=1);

namespace App\Data\HouseData;

final readonly class DatasetData
{
    /**
     * @param  list<string>  $columns  Exposed column names, in display order.
     */
    public function __construct(
        public int $connectionId,
        public string $name,
        public string $label,
        public ?string $description,
        public string $source,
        public array $columns,
        public bool $isActive,
    ) {}
}
