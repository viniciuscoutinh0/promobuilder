<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\AppEnvironment;
use App\Enums\TableAccess;
use App\Models\Project;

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
