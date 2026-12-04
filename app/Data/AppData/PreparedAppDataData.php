<?php

declare(strict_types=1);

namespace App\Data\AppData;

use App\Data\Apps\AppManifestData;

/**
 * What a build stores about the app's database: the manifest with compiled queries, and the
 * migrations to apply to production when the version is published.
 */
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
