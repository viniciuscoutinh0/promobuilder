<?php

declare(strict_types=1);

namespace App\Data\HouseData;

use App\Enums\SourceAccess;
use App\Enums\SourceStatus;

/**
 * What narrows the admin's list of datasets or named queries. `folder` null means every folder,
 * '' only the sources outside any folder.
 */
final readonly class SourceFilterData
{
    public function __construct(
        public string $search = '',
        public ?string $folder = null,
        public ?int $connectionId = null,
        public ?SourceStatus $status = null,
        public ?SourceAccess $access = null,
    ) {}
}
