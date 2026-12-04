<?php

declare(strict_types=1);

namespace App\Data\AppData;

use App\Data\Apps\AppManifestData;

final readonly class PreparedAppDataData
{
    /**
     * @param  list<array{name: string, sql: string}>  $migrations
     */
    public function __construct(
        public AppManifestData $manifest,
        public array $migrations,
    ) {}
}
