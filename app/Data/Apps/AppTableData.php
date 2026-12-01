<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\AppEnvironment;
use App\Enums\TableAccess;
use App\Models\Project;

/**
 * One table of the app's database as the gateway serves it to the signed-in user.
 */
final readonly class AppTableData
{
    public function __construct(
        public Project $project,
        public AppEnvironment $environment,
        public string $name,
        public TableAccess $access,
        public int $userId,
    ) {}
}
