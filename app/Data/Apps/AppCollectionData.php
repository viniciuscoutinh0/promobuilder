<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\AppEnvironment;
use App\Enums\CollectionAccess;

/**
 * One app collection as seen by one user: the scope every record read or write runs in.
 */
final readonly class AppCollectionData
{
    public function __construct(
        public int $projectId,
        public AppEnvironment $environment,
        public string $name,
        public CollectionAccess $access,
        public int $userId,
    ) {}
}
