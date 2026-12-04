<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Data\AppData\AppTableSchemaData;
use App\Enums\AppEnvironment;
use App\Enums\TableAccess;
use App\Models\Project;

/**
 * A table of an app's database as one user reaches it. Built by AppTableStore, which checks that
 * the table exists.
 */
final readonly class AppTableData
{
    public function __construct(
        public Project $project,
        public AppEnvironment $environment,
        public string $name,
        public TableAccess $access,
        public int $userId,
        public AppTableSchemaData $schema,
    ) {}
}
