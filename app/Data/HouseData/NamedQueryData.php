<?php

declare(strict_types=1);

namespace App\Data\HouseData;

use App\Enums\SourceAccess;

final readonly class NamedQueryData
{
    /**
     * @param  list<array{name: string, type: string, required: bool}>  $parameters
     */
    public function __construct(
        public int $connectionId,
        public string $name,
        public string $label,
        public ?string $description,
        public string $sql,
        public array $parameters,
        public bool $isActive,
        public SourceAccess $access,
        /** As typed: blank is the root; the Action trims it and matches an existing folder. */
        public ?string $folder = null,
    ) {}
}
