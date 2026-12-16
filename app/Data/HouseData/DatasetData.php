<?php

declare(strict_types=1);

namespace App\Data\HouseData;

use App\Enums\SourceAccess;

final readonly class DatasetData
{
    /**
     * @param  list<string>  $columns
     */
    public function __construct(
        public int $connectionId,
        public string $name,
        public string $label,
        public ?string $description,
        public string $source,
        public array $columns,
        public bool $isActive,
        public SourceAccess $access,
        public ?string $folder = null,
    ) {}
}
